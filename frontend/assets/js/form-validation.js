const FormErrors = (() => {
    const errors = new WeakMap();
    const summaries = new WeakMap();
    let nextId = 0;

    function clear(field) {
        const error = errors.get(field);
        if (!error) return;
        const descriptions = (field.getAttribute("aria-describedby") || "").split(/\s+/).filter(id => id && id !== error.id);
        if (descriptions.length) field.setAttribute("aria-describedby", descriptions.join(" "));
        else field.removeAttribute("aria-describedby");
        field.removeAttribute("aria-invalid");
        error.remove();
        errors.delete(field);
    }

    function show(field, message) {
        let error = errors.get(field);
        if (!error) {
            error = document.createElement("small");
            error.className = "fz-field-error";
            error.id = "fz-field-error-" + ++nextId;
            error.setAttribute("aria-live", "polite");
            const wrapper = field.closest(".input-with-toggle, .input-group, .form-check");
            const anchor = wrapper || field;
            anchor.after(error);
            field.setAttribute("aria-describedby", [field.getAttribute("aria-describedby"), error.id].filter(Boolean).join(" "));
            errors.set(field, error);
        }
        field.setAttribute("aria-invalid", "true");
        error.textContent = message;
    }

    function message(field) {
        const validity = field.validity;
        if (validity.customError) return field.validationMessage;
        if (validity.valueMissing) return field.type === "checkbox" ? "Vui lòng đánh dấu ô này." : "Vui lòng điền hoặc chọn thông tin này.";
        if (validity.typeMismatch && field.type === "email") return "Vui lòng nhập email hợp lệ.";
        if (validity.tooShort) return "Vui lòng nhập ít nhất " + field.minLength + " ký tự.";
        if (validity.tooLong) return "Vui lòng nhập tối đa " + field.maxLength + " ký tự.";
        if (validity.rangeUnderflow) return "Giá trị tối thiểu là " + field.min + ".";
        if (validity.rangeOverflow) return "Giá trị tối đa là " + field.max + ".";
        if (field.title && validity.patternMismatch) return field.title;
        return "Giá trị đã nhập không hợp lệ.";
    }

    function summary(form, text) {
        let error = summaries.get(form);
        if (!error) {
            error = document.createElement("p");
            error.className = "fz-field-error";
            error.setAttribute("role", "alert");
            (form.querySelector("[data-form-errors]") || form).append(error);
            summaries.set(form, error);
        }
        error.textContent = text;
    }

    document.addEventListener("submit", event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.noValidate) return;
        summaries.get(form)?.replaceChildren();
        let firstInvalid;
        for (const field of form.elements) {
            if (field.willValidate && !field.validity.valid) {
                show(field, message(field));
                firstInvalid ??= field;
            } else {
                clear(field);
            }
        }
        if (firstInvalid) {
            event.preventDefault();
            event.stopImmediatePropagation();
            firstInvalid.focus();
        }
    }, true);

    for (const eventName of ["input", "change"]) {
        document.addEventListener(eventName, event => clear(event.target));
    }
    document.addEventListener("reset", event => {
        Array.from(event.target.elements).forEach(clear);
        summaries.get(event.target)?.replaceChildren();
    });
    return { show, clear, summary };
})();
