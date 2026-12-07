// SELECTED_DATE is set by a small inline <script> in pbs.blade.php
const SELECTED_DATE = window.PBS_SELECTED_DATE;

function toggleCategoryPicker(key) {
    const picker = document.querySelector(`[data-category-picker="${key}"]`);
    const panel = picker?.querySelector('[data-category-panel]');
    if (!picker || !panel) return;
    const opening = panel.classList.contains('hidden');
    document.querySelectorAll('[data-category-panel]').forEach((item) => item.classList.add('hidden'));
    if (opening) {
        panel.classList.remove('hidden');
        const search = picker.querySelector('[data-category-search]');
        if (search) { search.value = ''; renderCategoryChoices(key); search.focus(); }
    }
}

function renderCategoryChoices(key) {
    const picker = document.querySelector(`[data-category-picker="${key}"]`);
    const select = document.getElementById(`${key}-category`);
    const list = picker?.querySelector('[data-category-options]');
    if (!picker || !select || !list) return;
    const query = (picker.querySelector('[data-category-search]')?.value || '').trim().toLowerCase();
    list.replaceChildren();
    Array.from(select.options).forEach((option) => {
        const label = option.value ? option.textContent.trim() : 'All categories';
        if (query && !label.toLowerCase().includes(query)) return;
        const item = document.createElement('button');
        item.type = 'button';
        item.setAttribute('role', 'option');
        item.setAttribute('aria-selected', String(option.value === select.value));
        item.className = 'block w-full rounded-lg px-3 py-2 text-left text-xs text-slate-700 hover:bg-blue-50';
        item.textContent = label;
        item.addEventListener('click', () => {
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            picker.querySelector('[data-category-label]').textContent = label;
            picker.querySelector('[data-category-panel]').classList.add('hidden');
        });
        list.appendChild(item);
    });
    if (!list.childElementCount) list.innerHTML = '<p class="px-3 py-3 text-center text-xs text-slate-400">No categories found.</p>';
}

document.addEventListener('DOMContentLoaded', () => {
    ['add', 'edit'].forEach((key) => {
        const picker = document.querySelector(`[data-category-picker="${key}"]`);
        const select = document.getElementById(`${key}-category`);
        if (picker && select) picker.querySelector('[data-category-label]').textContent = select.selectedOptions[0]?.textContent.trim() || 'All categories';
    });
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-category-picker]')) return;
        document.querySelectorAll('[data-category-panel]').forEach((item) => item.classList.add('hidden'));
    });
});

function filterSubjectsByCategory() {
    const catSel = document.getElementById("add-category");
    const subSel = document.getElementById("add-subject");
    if (!catSel || !subSel) return;
    populateSubjectOptions(
        subSel,
        catSel.value,
        "add-section",
        "add-department",
        false,
    );
}

function populateSubjectOptions(
    select,
    category,
    sectionId,
    departmentId,
    includeCourseName,
) {
    const section = document.getElementById(sectionId);
    const selectedSection = section?.options[section.selectedIndex];
    const year = selectedSection?.dataset.yearLevel || "";
    const department = selectedSection?.dataset.deptId || document.getElementById(departmentId)?.value || "";
    const semester = String(window.ACTIVE_COURSE_SEMESTER || "");
    const filteredSubjects = (window.ALL_SUBJECTS_LIST || []).filter((subject) => {
        // A selected category browses matching courses globally.
        if (category) return String(subject.cat) === String(category);
        const departmentMatch = !department || String(subject.dept) === String(department);
        const yearMatch = !year || String(subject.year) === String(year);
        const semMatch =
            subject.code === "REC" ||
            !semester ||
            String(subject.sem) === semester;
        return departmentMatch && yearMatch && semMatch;
    });
    // A shared course can have both its owner row and a reference-link row.
    // Only show one selectable course ID in the dropdown.
    const subjects = [...new Map(filteredSubjects.map((subject) => [String(subject.id), subject])).values()];

    select.innerHTML = '<option value="">-- Select Subject --</option>';
    subjects.forEach((subject) => {
        const option = document.createElement("option");
        option.value = subject.id;
        option.textContent =
            subject.code +
            " — " +
            subject.name +
            (subject.deptCode ? ` (${subject.deptCode})` : "");
        option.dataset.departmentId = subject.dept || "";
        option.dataset.yearLevel = subject.year || "";
        option.dataset.semester = subject.sem || "";
        option.dataset.category = subject.cat || "";
        option.dataset.courseCode = subject.code || "";
        option.dataset.lectureHours = subject.lecHours || 0;
        option.dataset.labHours = subject.labHours || 0;
        if (includeCourseName) option.dataset.courseName = subject.name || "";
        select.appendChild(option);
    });
}

/* ── Edit modal category filter ── */
function filterEditSubjectsByCategory() {
    const catSel = document.getElementById("edit-category");
    const subSel = document.getElementById("edit-subject");
    if (!catSel || !subSel) return;

    populateSubjectOptions(
        subSel,
        catSel.value,
        "edit-section",
        "edit-department",
        false,
    );
}

/* ── modal helpers ── */
const PBS_EDITOR_MODAL_IDS = [
    "modal-add-schedule",
    "modal-edit-schedule",
    "modal-delete-schedule",
];

// Keep editor overlays outside layout containers that can clip fixed dialogs.
function mountPbsEditorModals() {
    PBS_EDITOR_MODAL_IDS.forEach((id) => {
        const modal = document.getElementById(id);
        if (modal && modal.parentElement !== document.body)
            document.body.appendChild(modal);
    });
}
function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.removeAttribute("hidden");
    Object.assign(modal.style, {
        display: "flex",
        position: "fixed",
        inset: "0",
        zIndex: "1000",
        background: "rgba(15, 23, 42, .55)",
        alignItems: "center",
        justifyContent: "center",
    });
    modal.classList.add("active");
}
function closeModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.style.display = "none";
    modal.setAttribute("hidden", "");
    modal.classList.remove("active");
}

mountPbsEditorModals();

document.querySelectorAll(".modal-overlay").forEach((overlay) => {
    overlay.addEventListener("click", (e) => {
        if (e.target === overlay) closeModal(overlay.id);
    });
});

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]').content;
}

let toastTimeout;
function showToast(msg) {
    const t = document.getElementById("toast");
    const m = document.getElementById("toast-msg");
    if (!t || !m) return;
    if (t.parentElement !== document.body) {
        document.body.appendChild(t);
    }
    m.textContent = msg;
    clearTimeout(toastTimeout);
    t.classList.add("show");
    toastTimeout = setTimeout(() => t.classList.remove("show"), 3200);
}

function showInlineError(boxId, msg) {
    const box = document.getElementById(boxId);
    if (!box) return;
    const msgEl = box.querySelector('[id$="-msg"]') || box;
    msgEl.textContent = msg;
    box.classList.remove("hidden");
    box.scrollIntoView({ behavior: "smooth", block: "nearest" });
}
function clearInlineError(boxId) {
    const box = document.getElementById(boxId);
    if (box) box.classList.add("hidden");
}

function setButtonLoading(button, loading, label = "Saving...") {
    if (!button) return;
    if (!button.dataset.idleHtml) button.dataset.idleHtml = button.innerHTML;
    button.disabled = loading;
    button.setAttribute("aria-busy", String(loading));
    button.innerHTML = loading
        ? `<span class="inline-flex items-center gap-2"><span aria-hidden="true" class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"></span>${label}</span>`
        : button.dataset.idleHtml;
}

function setAddButtonsLoading(loading, keepOpen = false) {
    const confirm = document.getElementById("add-submit");
    const another = document.getElementById("add-another-submit");
    if (!loading) {
        setButtonLoading(confirm, false);
        setButtonLoading(another, false);
        return;
    }
    setButtonLoading(confirm, !keepOpen, "Saving schedule...");
    setButtonLoading(another, keepOpen, "Saving & preparing next...");
    (keepOpen ? confirm : another).disabled = true;
}

function togglePbsTeacherPicker() {
    const panel = document.getElementById("pbs-teacher-panel");
    const trigger = document.getElementById("pbs-teacher-trigger");
    if (!panel || !trigger) return;
    panel.classList.toggle("hidden");
    trigger.setAttribute(
        "aria-expanded",
        String(!panel.classList.contains("hidden")),
    );
    if (!panel.classList.contains("hidden")) {
        const search = document.getElementById("pbs-teacher-search");
        search.value = "";
        filterPbsTeachers("");
        setTimeout(() => search.focus(), 30);
    }
}

function filterPbsTeachers(query) {
    const q = query.trim().toLowerCase();
    const options = [...document.querySelectorAll(".pbs-teacher-option")];
    options.forEach((option) => {
        option.style.display = option.dataset.name.includes(q) ? "" : "none";
    });
    const empty = document.getElementById("pbs-teacher-empty");
    if (empty)
        empty.classList.toggle(
            "hidden",
            options.some((option) => option.style.display !== "none"),
        );
}

function selectPbsTeacher(option) {
    document.getElementById("add-faculty").value = option.dataset.id;
    document.getElementById("pbs-teacher-label").textContent =
        option.dataset.label;
    document
        .getElementById("pbs-teacher-trigger")
        .classList.remove("text-slate-600");
    document
        .getElementById("pbs-teacher-trigger")
        .classList.add("text-slate-800");
    document.querySelectorAll(".pbs-teacher-option").forEach((item) => {
        const selected = item === option;
        item.setAttribute("aria-selected", String(selected));
        item.classList.toggle("bg-indigo-50", selected);
        item.querySelector(".pbs-teacher-check").classList.toggle(
            "hidden",
            !selected,
        );
    });
    document.getElementById("pbs-teacher-panel").classList.add("hidden");
    document
        .getElementById("pbs-teacher-trigger")
        .setAttribute("aria-expanded", "false");
}

function setPbsEditTeacher(facultyId) {
    const option = [...document.querySelectorAll(".pbs-edit-teacher-option")]
        .find((item) => item.dataset.id === String(facultyId || ""));
    const input = document.getElementById("edit-faculty");
    const label = document.getElementById("pbs-edit-teacher-label");
    if (input) input.value = option?.dataset.id || "";
    if (label) label.textContent = option?.dataset.label || "Choose a professor";
    document.querySelectorAll(".pbs-edit-teacher-option").forEach((item) => {
        const selected = item === option;
        item.setAttribute("aria-selected", String(selected));
        item.classList.toggle("bg-indigo-50", selected);
        item.querySelector(".pbs-edit-teacher-check")?.classList.toggle("hidden", !selected);
    });
}

function togglePbsEditTeacherPicker() {
    const panel = document.getElementById("pbs-edit-teacher-panel");
    const trigger = document.getElementById("pbs-edit-teacher-trigger");
    if (!panel || !trigger) return;
    panel.classList.toggle("hidden");
    trigger.setAttribute("aria-expanded", String(!panel.classList.contains("hidden")));
    if (!panel.classList.contains("hidden")) {
        const search = document.getElementById("pbs-edit-teacher-search");
        search.value = "";
        filterPbsEditTeachers("");
        setTimeout(() => search.focus(), 30);
    }
}

function filterPbsEditTeachers(query) {
    const q = query.trim().toLowerCase();
    const options = [...document.querySelectorAll(".pbs-edit-teacher-option")];
    options.forEach((option) => { option.style.display = option.dataset.name.includes(q) ? "" : "none"; });
    document.getElementById("pbs-edit-teacher-empty")?.classList.toggle("hidden", options.some((option) => option.style.display !== "none"));
}

function selectPbsEditTeacher(option) {
    setPbsEditTeacher(option.dataset.id);
    document.getElementById("pbs-edit-teacher-panel")?.classList.add("hidden");
    document.getElementById("pbs-edit-teacher-trigger")?.setAttribute("aria-expanded", "false");
}

document.addEventListener("click", (event) => {
    const picker = document.getElementById("pbs-teacher-picker");
    if (!picker || picker.contains(event.target)) return;
    document.getElementById("pbs-teacher-panel")?.classList.add("hidden");
    document
        .getElementById("pbs-teacher-trigger")
        ?.setAttribute("aria-expanded", "false");
});

document.addEventListener("click", (event) => {
    const picker = document.getElementById("pbs-edit-teacher-picker");
    if (picker?.contains(event.target)) return;
    document.getElementById("pbs-edit-teacher-panel")?.classList.add("hidden");
    document.getElementById("pbs-edit-teacher-trigger")?.setAttribute("aria-expanded", "false");
});

/*
  Backend responses come back as { success, conflict, message }.
  - conflict === true  -> a double-booking (teacher/room/section already
    busy at an overlapping time). Nothing was saved. Per spec, this is
    surfaced as the bottom-right toast, not inline in the modal, and the
    modal stays open with the form untouched so you can pick another slot.
  - conflict === false (or absent) -> a plain validation/server error,
    shown inline in the modal as before.
*/
function handleScheduleError(data, inlineBoxId) {
    let message;
    if (data.conflict) {
        const detail = data.message || "That slot is already taken.";
        message = /^overlapping schedule:/i.test(detail)
            ? detail
            : `Overlapping schedule: ${detail}`;
    } else if (data.errors) {
        message =
            Object.values(data.errors).flat()[0] ||
            data.message ||
            "Validation failed.";
    } else if (data.message) {
        message = data.message;
    } else {
        message = "Something went wrong.";
    }
    if (/overextension/i.test(message) && !/^overextension:/i.test(message)) {
        message = `Overextension: ${message}`;
    }
    showToast(message);
    showInlineError(inlineBoxId, message);
}

/* ── clock ── */
function tickClock() {
    const el = document.getElementById("ph-clock");
    if (!el) return;
    const now = new Date().toLocaleTimeString("en-US", {
        timeZone: "Asia/Manila",
        hour: "2-digit",
        minute: "2-digit",
        hour12: true,
    });
    el.textContent = `${now} (Philippine Time)`;
}
tickClock();
setInterval(tickClock, 30000);

/* ── SHIFT TOGGLE ── */
function getCurrentShift() {
    return new URLSearchParams(window.location.search).get("shift") || "day";
}

function getShiftValue() {
    return getCurrentShift() === "night" ? "evening" : "day";
}

// Shift grid ranges in minutes since midnight.
// Day = 7:00 AM–4:00 PM, Evening = 4:00 PM–10:00 PM.
function getShiftGridRange() {
    return getShiftValue() === "evening"
        ? { start: 16 * 60, end: 22 * 60, label: "Evening (4:00 PM–10:00 PM)" }
        : { start: 7 * 60, end: 16 * 60, label: "Day (7:00 AM–4:00 PM)" };
}

// Returns an error message string if start/end fall outside the shift grid, otherwise null.
function validateTimeInRange(startTime, endTime) {
    const range = {
        start: 7 * 60,
        end: 22 * 60,
    };
    const toMinutes = (hhmm) => {
        const [h, m] = hhmm.split(":").map(Number);
        return h * 60 + m;
    };
    const sMin = toMinutes(startTime);
    const eMin = toMinutes(endTime);
    if (!Number.isFinite(sMin) || !Number.isFinite(eMin)) {
        return "Enter both a valid start and end time.";
    }
    if (sMin % 30 !== 0 || eMin % 30 !== 0) {
        return "Start and end times must be on 30-minute increments.";
    }
    if (sMin < range.start || eMin > range.end) {
        const fmt = (mins) => {
            const h = Math.floor(mins / 60);
            const m = mins % 60;
            const ampm = h >= 12 ? "PM" : "AM";
            const h12 = h % 12 === 0 ? 12 : h % 12;
            return `${h12}:${String(m).padStart(2, "0")} ${ampm}`;
        };
        return `Schedules must be between ${fmt(range.start)} and ${fmt(range.end)}. A class may cross between the day and evening grids.`;
    }
    return null;
}

function setShift(shift) {
    if (shift === getCurrentShift()) return;
    // A saved Add Another draft should not reopen the schedule editor after
    // switching between Day and Evening, especially over the export preview.
    try {
        sessionStorage.removeItem("pbs-add-another");
    } catch (_) {}
    const params = new URLSearchParams(window.location.search);
    params.set("shift", shift);
    window.location.search = params.toString();
}

function paintShift() {
    const shift = getCurrentShift();
    const dayBtn = document.getElementById("shift-day");
    const nightBtn = document.getElementById("shift-night");
    if (!dayBtn || !nightBtn) return;

    if (shift === "day") {
        dayBtn.className =
            "px-2.5 py-1.5 text-[11px] font-bold uppercase bg-blue-600 text-white rounded-l";
        nightBtn.className =
            "px-2.5 py-1.5 text-[11px] font-bold uppercase bg-white text-slate-700 border-l border-slate-300 rounded-r";
    } else {
        dayBtn.className =
            "px-2.5 py-1.5 text-[11px] font-bold uppercase bg-white text-slate-700 rounded-l";
        nightBtn.className =
            "px-2.5 py-1.5 text-[11px] font-bold uppercase bg-blue-600 text-white border-l border-slate-300 rounded-r";
    }
}
paintShift();

/* ── filters / date nav ── */
function applyFilters() {
    // Applying a section/semester filter leaves the add form's page context.
    // Do not restore its draft over the newly selected PBS.
    try {
        sessionStorage.removeItem("pbs-add-another");
    } catch (_) {}
    const params = new URLSearchParams(window.location.search);
    const department =
        document.getElementById("filter-department")?.value || "";
    const section = document.getElementById("filter-section")?.value || "";
    const academicYear = document.getElementById("filter-academic-year")?.value || "";

    academicYear ? params.set("academic_year", academicYear) : params.delete("academic_year");
    department
        ? params.set("department", department)
        : params.delete("department");
    section ? params.set("section", section) : params.delete("section");
    const semester = document.getElementById("filter-semester")?.value || "";
    semester ? params.set("semester", semester) : params.delete("semester");
    const sectionShift = window.PBS_SECTION_SHIFT_FILTER || "all";
    const sectionYear = window.PBS_SECTION_YEAR_FILTER || "all";
    sectionShift === "all"
        ? params.delete("section_shift")
        : params.set("section_shift", sectionShift);
    sectionYear === "all"
        ? params.delete("section_year")
        : params.set("section_year", sectionYear);
    params.set("shift", getCurrentShift());

    window.location.search = params.toString();
}

function applyAcademicYear() {
    const params = new URLSearchParams(window.location.search);
    const academicYear = document.getElementById("filter-academic-year")?.value || "";
    academicYear ? params.set("academic_year", academicYear) : params.delete("academic_year");
    params.delete("semester");
    try { sessionStorage.removeItem("pbs-add-another"); } catch (_) {}
    window.location.search = params.toString();
}

function shiftDate(delta) {
    try {
        sessionStorage.removeItem("pbs-add-another");
    } catch (_) {}
    const d = new Date(SELECTED_DATE + "T00:00:00");
    d.setDate(d.getDate() + delta);
    const params = new URLSearchParams(window.location.search);
    params.set("date", d.toISOString().slice(0, 10));
    if (!params.has("shift")) params.set("shift", getCurrentShift());
    window.location.search = params.toString();
}

/* ── ADD (opened by clicking an empty grid cell) ── */
function addMinutesToTime(hhmm, minutesToAdd) {
    const [h, m] = hhmm.split(":").map(Number);
    const total = (h * 60 + m + minutesToAdd) % (24 * 60);
    const hh = String(Math.floor(total / 60)).padStart(2, "0");
    const mm = String(total % 60).padStart(2, "0");
    return `${hh}:${mm}`;
}

/**
 * Filter subject dropdown options by the year level and semester of the selected section.
 * e.g. Section "1-A" (year_level=1) → only show 1st-year subjects.
 * Also respects active semester filter.
 */
function filterSubjectsBySection(sectionSelectId, subjectSelectId) {
    if (sectionSelectId.startsWith("edit")) filterEditSubjectsByCategory();
    else filterSubjectsByCategory();
}

function syncAddScopeToHeader() {
    const headerDepartment = document.getElementById("filter-department");
    const headerSection = document.getElementById("filter-section");
    const addDepartment = document.getElementById("add-department");
    const addSection = document.getElementById("add-section");

    if (!headerDepartment || !headerSection || !addDepartment || !addSection)
        return;

    const selectedHeaderSection = headerSection.selectedOptions[0];
    const departmentId =
        headerDepartment.value || selectedHeaderSection?.dataset.deptId || "";

    addDepartment.value = departmentId;
    addDepartment.dispatchEvent(new Event("change"));

    const matchingSection = Array.from(addSection.options).some(
        (option) => option.value && option.value === headerSection.value,
    );
    addSection.value = matchingSection ? headerSection.value : "";
    filterSubjectsBySection("add-section", "add-subject");
}

document.addEventListener("DOMContentLoaded", () => {
    const headerDept = document.getElementById("filter-department");
    const headerSection = document.getElementById("filter-section");
    if (headerDept && headerSection) {
        const picker = document.getElementById("pbs-section-picker");
        const pickerTrigger = document.getElementById(
            "pbs-section-picker-trigger",
        );
        const pickerMenu = document.getElementById("pbs-section-picker-menu");
        const pickerSearch = document.getElementById("pbs-section-search");
        const sectionRows = Array.from(
            document.querySelectorAll("[data-section-option]"),
        );
        const sectionGroups = Array.from(
            document.querySelectorAll("[data-section-group]"),
        );
        const noSectionResults = document.getElementById(
            "pbs-section-no-results",
        );

        const filterSections = () => {
            const deptId = headerDept.value;
            const shift = window.PBS_SECTION_SHIFT_FILTER || "all";
            const year = window.PBS_SECTION_YEAR_FILTER || "all";
            const search = (pickerSearch?.value || "").trim().toLowerCase();
            const options = Array.from(headerSection.options).filter(
                (option) => option.value,
            );
            const sectionMatchesDept = (section) =>
                !deptId || section.dataset.deptId === deptId;
            const sectionMatchesShift = (section) =>
                shift === "all" ||
                (shift === "evening"
                    ? section.dataset.isEvening === "1"
                    : section.dataset.isEvening !== "1");
            const sectionMatchesYear = (section) =>
                year === "all" || String(section.dataset.year || "") === year;

            options.forEach((option) => {
                if (!option.value) return;
                const show =
                    sectionMatchesDept(option) &&
                    sectionMatchesShift(option) &&
                    sectionMatchesYear(option);
                option.hidden = !show;
                option.style.display = show ? "" : "none";
            });
            if (headerSection.selectedOptions[0]?.hidden)
                headerSection.value = "";

            let visibleRowCount = 0;
            sectionRows.forEach((row) => {
                const show =
                    sectionMatchesDept(row) &&
                    sectionMatchesShift(row) &&
                    sectionMatchesYear(row) &&
                    (!search || row.dataset.search.includes(search));
                row.classList.toggle("hidden", !show);
                visibleRowCount += show ? 1 : 0;
            });
            sectionGroups.forEach((group) => {
                const visible = group.querySelectorAll(
                    "[data-section-option]:not(.hidden)",
                ).length;
                group.classList.toggle("hidden", visible === 0);
                const count = document.getElementById(
                    `section-group-count-${group.dataset.sectionGroup}`,
                );
                if (count) count.textContent = String(visible);
            });
            noSectionResults?.classList.toggle("hidden", visibleRowCount > 0);

            const shiftCounts = {
                all: options.filter(
                    (option) =>
                        sectionMatchesDept(option) &&
                        sectionMatchesYear(option),
                ).length,
                day: options.filter(
                    (option) =>
                        sectionMatchesDept(option) &&
                        sectionMatchesYear(option) &&
                        option.dataset.isEvening !== "1",
                ).length,
                evening: options.filter(
                    (option) =>
                        sectionMatchesDept(option) &&
                        sectionMatchesYear(option) &&
                        option.dataset.isEvening === "1",
                ).length,
            };
            Object.entries(shiftCounts).forEach(([key, count]) => {
                const node = document.getElementById(
                    `section-filter-count-${key}`,
                );
                if (node) node.textContent = String(count);
            });

            const years = ["all", "1", "2", "3", "4", "5"];
            years.forEach((key) => {
                const count = options.filter(
                    (option) =>
                        sectionMatchesDept(option) &&
                        sectionMatchesShift(option) &&
                        (key === "all" ||
                            String(option.dataset.year || "") === key),
                ).length;
                const node = document.getElementById(
                    `section-year-count-${key}`,
                );
                if (node) node.textContent = String(count);
            });

            document
                .querySelectorAll("[data-section-shift-filter]")
                .forEach((button) => {
                    const active = button.dataset.sectionShiftFilter === shift;
                    button.setAttribute("aria-pressed", String(active));
                    button.classList.toggle("bg-white", active);
                    button.classList.toggle("text-slate-800", active);
                    button.classList.toggle("shadow-sm", active);
                    button.classList.toggle("text-slate-500", !active);
                });
            document
                .querySelectorAll("[data-section-year-filter]")
                .forEach((button) => {
                    const active = button.dataset.sectionYearFilter === year;
                    button.setAttribute("aria-pressed", String(active));
                    button.classList.toggle("border-blue-200", active);
                    button.classList.toggle("bg-blue-50", active);
                    button.classList.toggle("text-blue-700", active);
                    button.classList.toggle("border-slate-200", !active);
                    button.classList.toggle("bg-white", !active);
                    button.classList.toggle("text-slate-500", !active);
                });
        };
        headerDept.addEventListener("change", filterSections);
        pickerSearch?.addEventListener("input", filterSections);
        filterSections();

        const setPickerFilter = (kind, value) => {
            const previousSection = headerSection.value;
            if (kind === "shift") window.PBS_SECTION_SHIFT_FILTER = value;
            else window.PBS_SECTION_YEAR_FILTER = value;
            filterSections();

            if (previousSection && !headerSection.value) {
                applyFilters();
                return;
            }
            const params = new URLSearchParams(window.location.search);
            const key = kind === "shift" ? "section_shift" : "section_year";
            value === "all" ? params.delete(key) : params.set(key, value);
            const query = params.toString();
            window.history.replaceState(
                {},
                "",
                `${window.location.pathname}${query ? `?${query}` : ""}${window.location.hash}`,
            );
        };

        document
            .querySelectorAll("[data-section-shift-filter]")
            .forEach((button) => {
                button.addEventListener("click", () =>
                    setPickerFilter(
                        "shift",
                        button.dataset.sectionShiftFilter || "all",
                    ),
                );
            });
        document
            .querySelectorAll("[data-section-year-filter]")
            .forEach((button) => {
                button.addEventListener("click", () =>
                    setPickerFilter(
                        "year",
                        button.dataset.sectionYearFilter || "all",
                    ),
                );
            });

        pickerTrigger?.addEventListener("click", () => {
            const opening = pickerMenu?.classList.contains("hidden") ?? false;
            pickerMenu?.classList.toggle("hidden", !opening);
            pickerTrigger.setAttribute("aria-expanded", String(opening));
            if (opening) pickerSearch?.focus();
        });
        sectionRows.forEach((row) => {
            row.addEventListener("click", () => {
                headerSection.value = row.dataset.sectionId || "";
                const option = headerSection.selectedOptions[0];
                const label = document.getElementById(
                    "pbs-section-picker-label",
                );
                const shiftLabel = document.getElementById(
                    "pbs-section-picker-shift",
                );
                if (label)
                    label.textContent =
                        option?.textContent.trim() || "Select section";
                if (shiftLabel)
                    shiftLabel.textContent =
                        option?.dataset.isEvening === "1" ? "Evening" : "Day";
                pickerMenu?.classList.add("hidden");
                pickerTrigger?.setAttribute("aria-expanded", "false");
                applyFilters();
            });
        });
        document.addEventListener("click", (event) => {
            if (picker && !picker.contains(event.target)) {
                pickerMenu?.classList.add("hidden");
                pickerTrigger?.setAttribute("aria-expanded", "false");
            }
        });
        pickerMenu?.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                pickerMenu.classList.add("hidden");
                pickerTrigger?.setAttribute("aria-expanded", "false");
                pickerTrigger?.focus();
            }
        });
    }

    const addDept = document.getElementById("add-department");
    if (addDept) {
        addDept.addEventListener("change", () => {
            const deptId = addDept.value;
            const sectionSelect = document.getElementById("add-section");
            const subjectSelect = document.getElementById("add-subject");
            const categorySelect = document.getElementById("add-category");
            const sections =
                (window.COLLEGE_SECTIONS && window.COLLEGE_SECTIONS[deptId]) ||
                [];
            const subjects = window.ALL_SUBJECTS_LIST || [];
            const allCategories = window.ALL_CATEGORIES || [];

            sectionSelect.innerHTML =
                '<option value="">-- Select Section --</option>';
            sections.forEach((sec) => {
                const opt = document.createElement("option");
                opt.value = sec.id;
                opt.textContent = sec.name;
                opt.dataset.deptId = sec.dept || deptId;
                opt.dataset.yearLevel = sec.year;
                opt.dataset.isEvening = String(sec.isEvening || "0");
                sectionSelect.appendChild(opt);
            });

            subjectSelect.innerHTML =
                '<option value="">-- Select Subject --</option>';
            subjects.forEach((sub) => {
                const opt = document.createElement("option");
                opt.value = sub.id;
                opt.textContent =
                    sub.code +
                    " — " +
                    sub.name +
                    (sub.deptCode ? ` (${sub.deptCode})` : "");
                opt.dataset.departmentId = sub.dept || deptId;
                opt.dataset.yearLevel = sub.year;
                opt.dataset.semester = sub.sem;
                opt.dataset.category = sub.cat;
                opt.dataset.courseCode = sub.code;
                opt.dataset.lectureHours = sub.lecHours;
                opt.dataset.labHours = sub.labHours;
                subjectSelect.appendChild(opt);
            });

            categorySelect.innerHTML = '<option value="">-- All --</option>';
            allCategories.forEach((cat) => {
                const opt = document.createElement("option");
                opt.value = cat;
                opt.textContent = cat;
                categorySelect.appendChild(opt);
            });

            filterSubjectsBySection("add-section", "add-subject");
        });
    }

    const addSec = document.getElementById("add-section");
    if (addSec) {
        addSec.addEventListener("change", () => {
            filterSubjectsBySection("add-section", "add-subject");
        });
    }

    const addCat = document.getElementById("add-category");
    if (addCat) {
        addCat.addEventListener("change", () => {
            filterSubjectsByCategory();
        });
    }

    const editSec = document.getElementById("edit-section");
    if (editSec) {
        editSec.addEventListener("change", () => {
            filterSubjectsBySection("edit-section", "edit-subject");
        });
    }

    const editCat = document.getElementById("edit-category");
    if (editCat) {
        editCat.addEventListener("change", () => {
            filterEditSubjectsByCategory();
        });
    }

    // Keep the add modal's locked department and section aligned with the header.
    if (addDept) {
        syncAddScopeToHeader();
    }
    restoreAddAnotherState();
});

function restoreAddAnotherState() {
    let rawState;
    try {
        rawState = sessionStorage.getItem("pbs-add-another");
    } catch {
        showToast(
            "The schedule was saved, but the add-another form could not be restored.",
        );
        return;
    }
    if (!rawState) return;

    let state;
    try {
        state = JSON.parse(rawState);
    } catch {
        sessionStorage.removeItem("pbs-add-another");
        showToast(
            "Could not restore the add-schedule form. Please select the course details again.",
        );
        return;
    }
    sessionStorage.removeItem("pbs-add-another");

    // Only restore the add form on the exact section, semester, and shift
    // where Save & Add Another was used. Discard drafts after navigation.
    if (state.restoreOnce !== true) return;

    const currentSection =
        document.getElementById("filter-section")?.value || "";
    const currentSemester =
        document.getElementById("filter-semester")?.value || "";
    if (
        !state.section ||
        !state.semester ||
        !state.shift ||
        state.section !== currentSection ||
        state.semester !== currentSemester ||
        state.shift !== getCurrentShift()
    ) {
        return;
    }

    syncAddScopeToHeader();
    const category = document.getElementById("add-category");
    if (category) category.value = state.category || "";
    if (category?.value) {
        filterSubjectsByCategory();
    } else {
        filterSubjectsBySection("add-section", "add-subject");
    }
    document.getElementById("add-subject").value = state.subject || "";
    document.getElementById("add-room").value = state.room || "";

    if (state.faculty) {
        const facultyOption = [
            ...document.querySelectorAll(".pbs-teacher-option"),
        ].find((option) => option.dataset.id === state.faculty);
        if (facultyOption) {
            selectPbsTeacher(facultyOption);
        } else {
            showToast(
                "The schedule was saved, but its professor is no longer available.",
            );
        }
    }
    openModal("modal-add-schedule");
}

function openAddModal(day, startTime) {
    clearInlineError("add-error");
    if (window.CAN_PLOT_SELECTED_SEMESTER === false) {
        showToast("Archived semesters are view only.");
        return;
    }
    clearInlineError("add-error");

    // Reset schedule details while keeping department and section fixed by the header.
    ["add-subject", "add-faculty", "add-room", "add-description"].forEach(
        (id) => {
            const el = document.getElementById(id);
            if (el) el.value = "";
        },
    );
    document.getElementById("pbs-teacher-label").textContent =
        "Choose a professor";
    document
        .getElementById("pbs-teacher-trigger")
        .classList.add("text-slate-600");
    document
        .getElementById("pbs-teacher-trigger")
        .classList.remove("text-slate-800");
    document.getElementById("pbs-teacher-panel").classList.add("hidden");
    document
        .getElementById("pbs-teacher-trigger")
        .setAttribute("aria-expanded", "false");
    document.querySelectorAll(".pbs-teacher-option").forEach((option) => {
        option.setAttribute("aria-selected", "false");
        option.classList.remove("bg-indigo-50");
        option.querySelector(".pbs-teacher-check").classList.add("hidden");
    });

    // Use the current header department and section for the locked modal fields.
    syncAddScopeToHeader();

    // Pre-fill day + times from the clicked cell
    document.querySelectorAll(".add-day-checkbox").forEach((input) => {
        input.checked = input.value === (day || "");
    });
    document.getElementById("add-start").value = startTime || "";
    document.getElementById("add-end").value = startTime
        ? addMinutesToTime(startTime, 60)
        : "";

    setAddButtonsLoading(false);
    openModal("modal-add-schedule");
}

function submitAdd(keepOpen = false) {
    clearInlineError("add-error");

    const payload = {
        subj_id: document.getElementById("add-subject").value,
        fac_id: document.getElementById("add-faculty").value,
        room_id: document.getElementById("add-room").value,
        sem_id: document.getElementById("add-semester").value,
        sec_id: document.getElementById("add-section").value,
        days: [...document.querySelectorAll(".add-day-checkbox:checked")].map(
            (input) => input.value,
        ),
        start_time: document.getElementById("add-start").value,
        end_time: document.getElementById("add-end").value,
        shift: getShiftValue(),
    };

    if (
        !payload.subj_id ||
        !payload.fac_id ||
        !payload.sec_id ||
        !payload.room_id ||
        !payload.sem_id ||
        !payload.days.length ||
        !payload.start_time ||
        !payload.end_time
    ) {
        const m =
            "Please select the professor, room, section, course, at least one day, and both times.";
        showToast(m);
        showInlineError("add-error", m);
        return;
    }
    if (payload.end_time <= payload.start_time) {
        const m = "End time must be later than start time.";
        showToast(m);
        showInlineError("add-error", m);
        return;
    }
    const rangeError = validateTimeInRange(
        payload.start_time,
        payload.end_time,
    );
    if (rangeError) {
        showToast(rangeError);
        showInlineError("add-error", rangeError);
        return;
    }

    setAddButtonsLoading(true, keepOpen);

    window.submitScheduleWithWorkloadOverride("/chair/pbs", payload)
        .then(({ data, cancelled }) => {
            if (cancelled) {
                setAddButtonsLoading(false);
                return;
            }
            if (data.success) {
                showToast(data.message || "Schedule added.");
                if (keepOpen) {
                    try {
                        sessionStorage.setItem(
                            "pbs-add-another",
                            JSON.stringify({
                                restoreOnce: true,
                                subject:
                                    document.getElementById("add-subject")
                                        .value,
                                room: document.getElementById("add-room").value,
                                faculty:
                                    document.getElementById("add-faculty")
                                        .value,
                                category:
                                    document.getElementById("add-category")
                                        .value,
                                section:
                                    document.getElementById("add-section")
                                        .value,
                                semester:
                                    document.getElementById("add-semester")
                                        .value,
                                shift: getCurrentShift(),
                            }),
                        );
                    } catch {
                        showToast(
                            "Schedule saved, but the add-another form could not be preserved.",
                        );
                    }
                    document
                        .querySelectorAll(".add-day-checkbox")
                        .forEach((input) => {
                            input.checked = false;
                        });
                    document.getElementById("add-start").value = "";
                    document.getElementById("add-end").value = "";
                    document.getElementById("add-description").value = "";
                    setAddButtonsLoading(false);
                } else {
                    closeModal("modal-add-schedule");
                }
                setTimeout(() => location.reload(), 800);
            } else {
                // 422 conflict → toast (bottom-right), modal stays open
                // other errors → inline in modal
                handleScheduleError(data, "add-error");
                setAddButtonsLoading(false);
            }
        })
        .catch(() => {
            showToast("Something went wrong. Please try again.");
            setAddButtonsLoading(false);
        });
}

/* ── EDIT ── */
function openEditModal(block) {
    clearInlineError("edit-error");
    if (window.CAN_PLOT_SELECTED_SEMESTER === false) {
        showToast("Archived semesters are view only.");
        return;
    }
    clearInlineError("edit-error");

    document.getElementById("edit-id").value = block.dataset.scheduleId || "";
    document.getElementById("edit-section").value = block.dataset.section || "";
    const categorySelect = document.getElementById("edit-category");
    if (categorySelect) categorySelect.value = "";
    // Filter subjects by section year level first, then set the subject
    filterSubjectsBySection("edit-section", "edit-subject");
    document.getElementById("edit-subject").value = block.dataset.subject || "";
    setPbsEditTeacher(block.dataset.faculty || "");
    document.getElementById("edit-day").value = block.dataset.day || "";
    document.getElementById("edit-start").value = block.dataset.start || "";
    document.getElementById("edit-end").value = block.dataset.end || "";

    // Room from data-room attribute on the schedule block
    const roomEl = document.getElementById("edit-room");
    if (roomEl) roomEl.value = block.dataset.room || "";

    setButtonLoading(document.getElementById("edit-submit"), false);
    openModal("modal-edit-schedule");
}

function submitEdit() {
    clearInlineError("edit-error");

    const id = document.getElementById("edit-id").value;
    const payload = {
        subj_id: document.getElementById("edit-subject").value,
        fac_id: document.getElementById("edit-faculty").value,
        room_id: document.getElementById("edit-room")?.value || "",
        sem_id: document.getElementById("edit-semester").value,
        sec_id: document.getElementById("edit-section").value,
        day: document.getElementById("edit-day").value,
        start_time: document.getElementById("edit-start").value,
        end_time: document.getElementById("edit-end").value,
        shift: getShiftValue(),
        _method: "PUT",
    };

    if (
        !payload.subj_id ||
        !payload.fac_id ||
        !payload.sec_id ||
        !payload.room_id ||
        !payload.sem_id ||
        !payload.day ||
        !payload.start_time ||
        !payload.end_time
    ) {
        const message =
            "Please fill in professor, room, semester, section, course, day, and both times.";
        showToast(message);
        showInlineError("edit-error", message);
        return;
    }
    if (payload.end_time <= payload.start_time) {
        const message = "End time must be later than start time.";
        showToast(message);
        showInlineError("edit-error", message);
        return;
    }
    const editRangeError = validateTimeInRange(
        payload.start_time,
        payload.end_time,
    );
    if (editRangeError) {
        showToast(editRangeError);
        return;
    }

    const btn = document.getElementById("edit-submit");
    setButtonLoading(btn, true, "Saving changes...");

    fetch(`/chair/pbs/${id}`, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": csrfToken(),
            Accept: "application/json",
        },
        body: JSON.stringify(payload),
    })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));

            if (data.success) {
                closeModal("modal-edit-schedule");
                showToast(data.message || "Schedule updated.");
                setTimeout(() => location.reload(), 800);
            } else {
                handleScheduleError(data, "edit-error");
                setButtonLoading(btn, false);
            }
        })
        .catch(() => {
            const message = "Something went wrong. Please try again.";
            showToast(message);
            showInlineError("edit-error", message);
            setButtonLoading(btn, false);
        });
}

/* ── DELETE ── */
let deleteCode = "";

function openDeleteModal(block) {
    clearInlineError("delete-error");
    if (window.CAN_PLOT_SELECTED_SEMESTER === false) {
        showToast("Archived semesters are view only.");
        return;
    }
    clearInlineError("delete-error");
    const id = block.dataset.scheduleId;
    document.getElementById("delete-id").value = id;

    deleteCode = String(id).replace(/-/g, "").slice(0, 8).toUpperCase();
    document.getElementById("delete-code").textContent = deleteCode;

    const input = document.getElementById("delete-confirm");
    input.value = "";
    validateDeleteCode();
    openModal("modal-delete-schedule");
    setTimeout(() => input.focus(), 50);
}

function validateDeleteCode() {
    const typed = document
        .getElementById("delete-confirm")
        .value.trim()
        .toUpperCase();
    const btn = document.getElementById("delete-submit");
    const ok = deleteCode !== "" && typed === deleteCode;
    btn.disabled = !ok;
    btn.classList.toggle("opacity-50", !ok);
    btn.classList.toggle("cursor-not-allowed", !ok);
}

function submitDelete() {
    clearInlineError("delete-error");
    const id = document.getElementById("delete-id").value;
    document.getElementById("delete-submit").disabled = true;

    fetch(`/chair/pbs/${id}`, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": csrfToken(),
            Accept: "application/json",
        },
        body: JSON.stringify({
            _method: "DELETE",
            sem_id: document.getElementById("filter-semester")?.value || "",
        }),
    })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (data.success) {
                closeModal("modal-delete-schedule");
                showToast(data.message || "Schedule deleted.");
                setTimeout(() => location.reload(), 800);
            } else {
                const message =
                    data.message || "Could not delete this schedule.";
                showToast(message);
                showInlineError("delete-error", message);
                validateDeleteCode();
            }
        })
        .catch(() => {
            const message = "Something went wrong. Please try again.";
            showToast(message);
            showInlineError("delete-error", message);
            validateDeleteCode();
        });
}

/* ── toolbar ── */
async function saveSectionCount() {
    const sectionId = document.getElementById("filter-section")?.value || "";
    const input = document.getElementById("section-student-count");
    const countRaw = input ? String(input.value).trim() : "";
    const count = countRaw === "" ? null : Number(countRaw);

    if (!sectionId) {
        showToast("Select a section to save its student count.");
        return;
    }
    if (count === null || !Number.isInteger(count) || count < 0 || count > 500) {
        showToast("Enter a whole number of students from 0 to 500.");
        return;
    }

    try {
        const res = await fetch("/chair/pbs/section/students", {
            method: "PUT",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-CSRF-TOKEN": csrfToken(),
                "X-Requested-With": "XMLHttpRequest",
            },
            credentials: "same-origin",
            body: JSON.stringify({
                sec_id: sectionId,
                sec_no_of_student: count,
                academic_year_id:
                    document.getElementById("filter-academic-year")?.value || null,
            }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            showToast(data.message || "Could not save student count.");
            return;
        }
        if (input && data.sec_no_of_student != null) {
            input.value = data.sec_no_of_student;
        }
        showToast(data.message || "Student count saved.");
        setTimeout(() => window.location.reload(), 350);
    } catch (e) {
        showToast("Network error saving student count.");
    }
}

function clearAll() {
    if (
        !confirm(
            "Clear all plotted schedules for the current filter? This cannot be undone.",
        )
    )
        return;
    if (window.CAN_PLOT_SELECTED_SEMESTER === false) {
        showToast("Archived semesters are view only.");
        return;
    }
    if (
        !confirm(
            "Clear all plotted schedules for the current filter? This cannot be undone.",
        )
    )
        return;

    const params = new URLSearchParams(window.location.search);
    const body = {
        section: params.get("section") || "",
        semester: params.get("semester") || "",
    };

    fetch("/chair/pbs/clear", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": csrfToken(),
            Accept: "application/json",
        },
        body: JSON.stringify(body),
    })
        .then(async (res) => {
            const data = await res.json().catch(() => ({}));
            if (data.success) {
                showToast(data.message || "Cleared.");
                setTimeout(() => location.reload(), 800);
            } else {
                showToast(data.message || "Could not clear schedules.");
            }
        })
        .catch(() => showToast("Something went wrong."));
}
let scheduleSummaryCloseTimer;

function toggleScheduleSummary() {
    const modal = document.getElementById("schedule-summary-modal");
    if (!modal) return;
    modal.classList.contains("hidden")
        ? openScheduleSummary()
        : closeScheduleSummary();
}

function openScheduleSummary() {
    const modal = document.getElementById("schedule-summary-modal");
    const panel = document.getElementById("schedule-summary-panel");
    const toggle = document.getElementById("schedule-summary-toggle");
    if (!modal || !panel) return;
    clearTimeout(scheduleSummaryCloseTimer);
    modal.classList.remove("hidden");
    modal.classList.add("flex");
    requestAnimationFrame(() => {
        modal.classList.remove("opacity-0");
        modal.classList.add("opacity-100");
        panel.classList.remove("scale-95");
        panel.classList.add("scale-100");
    });
    toggle?.setAttribute("aria-expanded", "true");
}

function closeScheduleSummary() {
    const modal = document.getElementById("schedule-summary-modal");
    const panel = document.getElementById("schedule-summary-panel");
    const toggle = document.getElementById("schedule-summary-toggle");
    if (!modal || modal.classList.contains("hidden")) return;
    modal.classList.remove("opacity-100");
    modal.classList.add("opacity-0");
    panel?.classList.remove("scale-100");
    panel?.classList.add("scale-95");
    toggle?.setAttribute("aria-expanded", "false");
    scheduleSummaryCloseTimer = setTimeout(() => {
        modal.classList.add("hidden");
        modal.classList.remove("flex");
    }, 200);
}

document.addEventListener("keydown", (event) => {
    if (event.key === "Escape") closeScheduleSummary();
});
