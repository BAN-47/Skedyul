const forbiddenCodeSymbols = [
    '<', '>', '[', ']', '{', '}', '(', ')', '/', '\\', ';', ':',
    '"', "'", '`', '~', '|', '&', '=', '*', '$', '%', '^', '?'
];

const message = 'Code symbols and brackets are not allowed. Remove < > [ ] { } and any other code-related symbols.';

function validateField(field) {
    if (!field || !field.value) {
        if (field) field.setCustomValidity('');
        return true;
    }

    const forbidden = forbiddenCodeSymbols.some((symbol) => field.value.includes(symbol));
    field.setCustomValidity(forbidden ? message : '');
    return !forbidden;
}

function initializeCodeSymbolValidation() {
    const fields = document.querySelectorAll(
        'input:not([type="file"]):not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]), textarea'
    );

    fields.forEach((field) => {
        field.addEventListener('input', () => validateField(field));
        field.addEventListener('change', () => validateField(field));
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const formFields = form.querySelectorAll(
                'input:not([type="file"]):not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]), textarea'
            );

            for (const field of formFields) {
                if (!validateField(field)) {
                    event.preventDefault();
                    field.reportValidity();
                    field.focus();
                    return;
                }
            }
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeCodeSymbolValidation);
} else {
    initializeCodeSymbolValidation();
}
