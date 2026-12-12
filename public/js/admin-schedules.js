(() => {
    const modal = document.getElementById("admin-schedule-modal");
    const error = document.getElementById("admin-schedule-error");
    const toast = document.getElementById("admin-schedule-toast");
    const deleteModal = document.getElementById("admin-schedule-delete-modal");
    const summaryModal = document.getElementById("admin-summary-modal");
    const summaryPanel = document.getElementById("admin-summary-panel");
    const summaryToggle = document.getElementById("admin-summary-toggle");
    let deleteId = "";
    let toastTimer;
    let summaryCloseTimer;

    window.openAdminSummary = () => {
        if (!summaryModal || !summaryPanel) return;
        window.clearTimeout(summaryCloseTimer);
        summaryModal.classList.remove("hidden");
        summaryModal.classList.add("flex");
        window.requestAnimationFrame(() => {
            summaryModal.classList.remove("opacity-0");
            summaryModal.classList.add("opacity-100");
            summaryPanel.classList.remove("scale-95");
            summaryPanel.classList.add("scale-100");
        });
        summaryToggle?.setAttribute("aria-expanded", "true");
    };

    window.closeAdminSummary = () => {
        if (!summaryModal || summaryModal.classList.contains("hidden")) return;
        summaryModal.classList.remove("opacity-100");
        summaryModal.classList.add("opacity-0");
        summaryPanel?.classList.remove("scale-100");
        summaryPanel?.classList.add("scale-95");
        summaryToggle?.setAttribute("aria-expanded", "false");
        summaryCloseTimer = window.setTimeout(() => {
            summaryModal.classList.add("hidden");
            summaryModal.classList.remove("flex");
        }, 200);
    };

    if (!modal) {
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape") window.closeAdminSummary?.();
        });
        return;
    }

    if (!window.ADMIN_SCHEDULE_URLS) {
        console.error("Admin schedule modal is missing its route configuration.");
    }

    const field = (name) => document.getElementById(`admin-schedule-${name}`);
    const sectionPicker = document.getElementById("admin-section-picker");
    const sectionSelect = document.getElementById("admin-schedule-section");
    const sectionTrigger = document.getElementById("admin-schedule-section-trigger");
    const sectionPanel = document.getElementById("admin-section-panel");
    const sectionSearch = document.getElementById("admin-section-search");
    const sectionLabel = document.getElementById("admin-section-label");
    const sectionOptions = document.getElementById("admin-section-options");
    const sectionEmpty = document.getElementById("admin-section-empty");
    const courseSelect = document.getElementById("admin-schedule-course");
    let sectionShiftFilter = "all";
    let sectionYearFilter = "all";

    const semesterNumber = String(window.ADMIN_SCHEDULE_URLS?.semesterNumber || "");
    const normalizeSemester = (value) => {
        const text = String(value || "").toLowerCase();
        if (text.includes("2nd") || text.includes("second")) return "2";
        if (text.includes("1st") || text.includes("first")) return "1";
        return text;
    };
    const filterCoursesForSection = ({ clearInvalid = false } = {}) => {
        if (!courseSelect) return;
        const selectedSection = sectionSelect?.selectedOptions[0];
        const departmentId = selectedSection?.dataset.departmentId || "";
        const collegeId = selectedSection?.dataset.collegeId || "";
        const yearLevel = selectedSection?.dataset.yearLevel || "";
        const selectedCourse = courseSelect.selectedOptions[0];
        [...courseSelect.options].forEach((option, index) => {
            if (index === 0) return;
            const specialCourse = option.dataset.isOjt === "1" || option.dataset.isRec === "1";
            const courseSemester = normalizeSemester(option.dataset.semester);
            const semesterMatches = !semesterNumber || courseSemester === semesterNumber || option.dataset.isRec === "1";
            const matches = semesterMatches && (specialCourse || (
                departmentId
                && String(option.dataset.departmentId || "") === String(departmentId)
                && String(option.dataset.collegeId || "") === String(collegeId)
                && String(option.dataset.yearLevel || "") === String(yearLevel)
            ));
            option.hidden = !matches;
            option.disabled = !matches;
        });

        if (selectedCourse?.value && (selectedCourse.hidden || selectedCourse.disabled)) {
            const sameCourseVisible = [...courseSelect.options].find((option) =>
                option.value === selectedCourse.value && !option.hidden && !option.disabled,
            );
            if (sameCourseVisible) {
                courseSelect.selectedIndex = sameCourseVisible.index;
            } else if (clearInvalid) {
                courseSelect.value = "";
                updateOjtFields(true);
            }
        }
    };

    // Admin can manage schedules for every college and department. Keep all
    // sections available regardless of the selected faculty's home program.
    const departmentSections = () => [...sectionSelect.options].filter((option) => option.value);
    const renderSectionPicker = () => {
        if (!sectionSelect || !sectionOptions) return;
        const options = departmentSections();
        const query = sectionSearch.value.trim().toLocaleLowerCase();
        const shiftMatches = (option, filter) => filter === "all"
            || (filter === "evening" ? option.dataset.isEvening === "1" : option.dataset.isEvening !== "1");
        const yearMatches = (option, filter) => filter === "all"
            || String(option.dataset.yearLevel || "") === filter;
        const visibleOptions = options.filter((option) =>
            shiftMatches(option, sectionShiftFilter)
            && yearMatches(option, sectionYearFilter)
            && (!query || option.textContent.toLocaleLowerCase().includes(query)),
        );
        sectionOptions.replaceChildren();

        ["day", "evening"].forEach((shift) => {
            const shiftOptions = visibleOptions.filter((option) =>
                (shift === "evening") === (option.dataset.isEvening === "1"),
            );
            if (!shiftOptions.length) return;
            const heading = document.createElement("p");
            heading.className = "sticky top-0 z-10 flex justify-between bg-white px-2 py-2 text-[10px] font-bold uppercase text-slate-500";
            heading.textContent = shift === "day" ? "☀ Day Sections" : "◐ Evening Sections";
            const count = document.createElement("span");
            count.className = "rounded bg-slate-100 px-2 text-slate-500";
            count.textContent = String(shiftOptions.length);
            heading.appendChild(count);
            sectionOptions.appendChild(heading);

            shiftOptions.forEach((option) => {
                const button = document.createElement("button");
                button.type = "button";
                button.role = "option";
                button.setAttribute("aria-selected", String(sectionSelect.value === option.value));
                button.className = `mb-1 flex w-full items-center justify-between rounded-lg border px-3 py-2 text-left text-xs transition ${
                    sectionSelect.value === option.value
                        ? "border-blue-200 bg-blue-50"
                        : "border-transparent hover:bg-blue-50"
                }`;
                const name = document.createElement("span");
                name.className = "truncate pr-3 font-semibold text-slate-700";
                name.textContent = option.textContent.trim();
                const details = document.createElement("span");
                details.className = "shrink-0 text-[10px] text-slate-400";
                const year = option.dataset.yearLevel ? `Year ${option.dataset.yearLevel}` : "Year not set";
                const students = `${option.dataset.studentCount || 0} students`;
                details.textContent = `${year} · ${students}`;
                button.append(name, details);
                button.addEventListener("click", () => {
                    sectionSelect.value = option.value;
                    sectionSelect.dispatchEvent(new Event("change", { bubbles: true }));
                    sectionPanel.classList.add("hidden");
                    sectionTrigger.setAttribute("aria-expanded", "false");
                });
                sectionOptions.appendChild(button);
            });
        });

        sectionEmpty.classList.toggle("hidden", visibleOptions.length > 0);
        const selected = sectionSelect.selectedOptions[0];
        sectionLabel.textContent = selected?.value ? selected.textContent.trim() : "Choose a section";

        ["all", "day", "evening"].forEach((filter) => {
            const count = options.filter((option) =>
                yearMatches(option, sectionYearFilter) && shiftMatches(option, filter),
            ).length;
            const countNode = sectionPicker.querySelector(`[data-admin-section-shift-count="${filter}"]`);
            if (countNode) countNode.textContent = String(count);
        });
        ["all", "1", "2", "3", "4", "5"].forEach((filter) => {
            const count = options.filter((option) =>
                shiftMatches(option, sectionShiftFilter) && yearMatches(option, filter),
            ).length;
            const countNode = sectionPicker.querySelector(`[data-admin-section-year-count="${filter}"]`);
            if (countNode) countNode.textContent = String(count);
        });
        sectionPicker.querySelectorAll("[data-admin-section-shift]").forEach((button) => {
            const active = button.dataset.adminSectionShift === sectionShiftFilter;
            button.classList.toggle("bg-blue-600", active);
            button.classList.toggle("text-white", active);
            button.classList.toggle("bg-white", !active);
        });
        sectionPicker.querySelectorAll("[data-admin-section-year]").forEach((button) => {
            const active = button.dataset.adminSectionYear === sectionYearFilter;
            button.classList.toggle("border-blue-300", active);
            button.classList.toggle("bg-blue-50", active);
            button.classList.toggle("text-blue-700", active);
        });
    };
    if (sectionPicker && sectionSelect && sectionTrigger && sectionPanel && sectionSearch && sectionLabel && sectionOptions && sectionEmpty) {
        sectionTrigger.addEventListener("click", () => {
            const opening = sectionPanel.classList.contains("hidden");
            sectionPanel.classList.toggle("hidden", !opening);
            sectionTrigger.setAttribute("aria-expanded", String(opening));
            if (opening) {
                sectionSearch.value = "";
                renderSectionPicker();
                sectionSearch.focus();
            }
        });
        sectionSearch.addEventListener("input", renderSectionPicker);
        sectionSelect.addEventListener("change", renderSectionPicker);
        sectionSelect.addEventListener("change", () => filterCoursesForSection({ clearInvalid: true }));
        sectionPicker.querySelectorAll("[data-admin-section-shift]").forEach((button) => {
            button.addEventListener("click", () => {
                sectionShiftFilter = button.dataset.adminSectionShift || "all";
                renderSectionPicker();
            });
        });
        sectionPicker.querySelectorAll("[data-admin-section-year]").forEach((button) => {
            button.addEventListener("click", () => {
                sectionYearFilter = button.dataset.adminSectionYear || "all";
                renderSectionPicker();
            });
        });
        document.addEventListener("click", (event) => {
            if (!sectionPicker.contains(event.target)) {
                sectionPanel.classList.add("hidden");
                sectionTrigger.setAttribute("aria-expanded", "false");
            }
        });
        renderSectionPicker();
    }
    filterCoursesForSection();

    const isOjtCourse = () => {
        const option = field("course").selectedOptions[0];
        const code = (option?.dataset.code || "").toLowerCase();
        const name = (option?.dataset.name || "").toLowerCase();
        return code.includes("ojt") || name.includes("on-the-job training");
    };
    const updateOjtFields = (show) => {
        const isOjt = show && isOjtCourse();
        document.getElementById("admin-schedule-section").closest("label").classList.toggle("hidden", isOjt);
        document.getElementById("admin-ojt-sections-wrap").classList.toggle("hidden", !isOjt);
        document.getElementById("admin-ojt-shift-wrap").classList.toggle("hidden", !isOjt);
        document.getElementById("admin-ojt-shift-wrap").classList.toggle("flex", isOjt);
    };
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || "";
    const visible = (element, show) => {
        element.classList.toggle("hidden", !show);
        element.classList.toggle("flex", show);
    };
    const notify = (message) => {
        toast.textContent = message;
        visible(toast, true);
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(() => visible(toast, false), 3500);
    };
    const showError = (element, message) => {
        element.textContent = message;
        visible(element, true);
    };
    const responseMessage = (data) => {
        if (data.message) return data.message;
        const messages = Object.values(data.errors || {}).flat();
        return messages[0] || "The schedule could not be saved.";
    };
    const send = async (url, method, payload) => {
        const response = await fetch(url, {
            method,
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrf,
                Accept: "application/json",
            },
            credentials: "same-origin",
            body: JSON.stringify(payload),
        });
        const data = await response.json().catch(() => ({
            message: `The server returned an unreadable response (${response.status}).`,
        }));
        return { response, data };
    };
    const timePlusHour = (time) => {
        if (!time) return "";
        const [hour, minute] = time.split(":").map(Number);
        const total = hour * 60 + minute + 60;
        if (total > 22 * 60) return "";
        return `${String(Math.floor(total / 60)).padStart(2, "0")}:${String(total % 60).padStart(2, "0")}`;
    };

    window.openAdminAddModal = (day = "", start = "") => {
        document.getElementById("admin-schedule-modal-title").textContent = "Add Schedule";
        document.getElementById("admin-schedule-id").value = "";
        field("faculty").value = document.querySelector('select[name="faculty"]').value;
        field("course").value = "";
        field("section").value = "";
        filterCoursesForSection({ clearInvalid: true });
        field("room").value = "";
        document.getElementById("admin-ojt-is-evening").checked = false;
        document.querySelectorAll(".admin-ojt-section").forEach((input) => {
            input.checked = false;
        });
        renderSectionPicker();
        field("shift").value = document.querySelector('select[name="shift"]').value;
        field("day").value = day || "Monday";
        field("start").value = start;
        field("end").value = timePlusHour(start);
        document.querySelectorAll(".admin-extra-day").forEach((input) => {
            input.checked = false;
        });
        document.getElementById("admin-schedule-days").classList.remove("hidden");
        updateOjtFields(true);
        error.classList.add("hidden");
        visible(modal, true);
    };

    window.openAdminEditModal = (block) => {
        document.getElementById("admin-schedule-modal-title").textContent = "Edit Schedule";
        document.getElementById("admin-schedule-id").value = block.dataset.id;
        field("faculty").value = block.dataset.faculty;
        field("course").value = block.dataset.course;
        field("section").value = block.dataset.section || "";
        filterCoursesForSection();
        renderSectionPicker();
        field("room").value = block.dataset.room || "";
        field("shift").value = block.dataset.shift || "day";
        field("day").value = block.dataset.day;
        field("start").value = block.dataset.start;
        field("end").value = block.dataset.end;
        document.getElementById("admin-schedule-days").classList.add("hidden");
        updateOjtFields(false);
        error.classList.add("hidden");
        visible(modal, true);
    };

    window.closeAdminScheduleModal = () => visible(modal, false);

    window.submitAdminSchedule = async () => {
        error.classList.add("hidden");
        const id = document.getElementById("admin-schedule-id").value;
        const day = field("day").value;
        const extraDays = [...document.querySelectorAll(".admin-extra-day:checked")].map((input) => input.value);
        const payload = {
            fac_id: field("faculty").value,
            subj_id: field("course").value,
            sec_id: field("section").value || null,
            room_id: field("room").value || null,
            sem_id: window.ADMIN_SCHEDULE_URLS.semester,
            shift: field("shift").value,
            start_time: field("start").value,
            end_time: field("end").value,
        };
        if (id) {
            payload.day = day;
        } else {
            payload.days = [...new Set([day, ...extraDays])];
        }

        const courseOption = field("course").selectedOptions[0];
        const isRec = courseOption?.dataset.code === "REC";
        const isOjt = isOjtCourse();
        const sectionIds = [...document.querySelectorAll(".admin-ojt-section:checked")].map((input) => input.value);
        if (!id && isOjt) {
            payload.sec_id = null;
            payload.sec_ids = sectionIds;
            payload.ojt_is_evening = document.getElementById("admin-ojt-is-evening").checked;
        }
        if (!payload.fac_id || !payload.subj_id || !payload.start_time || !payload.end_time) {
            showError(error, "Select a faculty member and course, and enter both times.");
            return;
        }
        if (!isRec && !isOjt && (!payload.sec_id || !payload.room_id)) {
            showError(error, "Select a section and room. They are optional only for REC.");
            return;
        }
        if (isOjt && !id && (!sectionIds.length || !payload.room_id)) {
            showError(error, "Select at least one Year 4 section and a room for shared OJT.");
            return;
        }
        if (payload.end_time <= payload.start_time) {
            showError(error, "End time must be later than start time.");
            return;
        }

        const button = document.getElementById("admin-schedule-submit");
        button.disabled = true;
        button.textContent = "Saving...";
        try {
            let result;
            if (id) {
                result = await send(
                    window.ADMIN_SCHEDULE_URLS.update.replace("__ID__", encodeURIComponent(id)),
                    "PUT",
                    payload,
                );
            } else {
                const outcome = await window.submitScheduleWithWorkloadOverride(
                    window.ADMIN_SCHEDULE_URLS.store,
                    payload,
                );
                if (outcome.cancelled) return;
                result = outcome;
            }
            if (!result.data.success) {
                showError(error, responseMessage(result.data));
                return;
            }
            notify(result.data.message || "Schedule saved.");
            window.closeAdminScheduleModal();
            window.setTimeout(() => window.location.reload(), 500);
        } catch {
            showError(error, "The request failed. Check your connection and try again.");
        } finally {
            button.disabled = false;
            button.textContent = "Save Schedule";
        }
    };

    field("course").addEventListener("change", () => updateOjtFields(true));
    field("faculty").addEventListener("change", () => {
        renderSectionPicker();
    });

    window.openAdminDeleteModal = (block) => {
        deleteId = block.dataset.id;
        const code = deleteId.replaceAll("-", "").slice(0, 8).toUpperCase();
        document.getElementById("admin-delete-code").textContent = code;
        document.getElementById("admin-delete-confirm").value = "";
        document.getElementById("admin-delete-error").classList.add("hidden");
        document.getElementById("admin-delete-submit").disabled = true;
        visible(deleteModal, true);
    };

    window.closeAdminDeleteModal = () => visible(deleteModal, false);

    document.getElementById("admin-delete-confirm").addEventListener("input", (event) => {
        const required = document.getElementById("admin-delete-code").textContent;
        document.getElementById("admin-delete-submit").disabled =
            event.target.value.trim().toUpperCase() !== required;
    });

    window.submitAdminDelete = async () => {
        const button = document.getElementById("admin-delete-submit");
        const errorBox = document.getElementById("admin-delete-error");
        button.disabled = true;
        try {
            const result = await send(
                window.ADMIN_SCHEDULE_URLS.destroy.replace("__ID__", encodeURIComponent(deleteId)),
                "DELETE",
                { sem_id: window.ADMIN_SCHEDULE_URLS.semester },
            );
            if (!result.data.success) {
                showError(errorBox, responseMessage(result.data));
                return;
            }
            notify(result.data.message || "Schedule deleted.");
            window.closeAdminDeleteModal();
            window.setTimeout(() => window.location.reload(), 500);
        } catch {
            showError(errorBox, "The request failed. Check your connection and try again.");
        } finally {
            button.disabled = false;
        }
    };

    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") {
            window.closeAdminScheduleModal();
            window.closeAdminDeleteModal();
            window.closeAdminSummary();
        }
    });
})();
