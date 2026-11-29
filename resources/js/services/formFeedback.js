// Se llama después de renderizar los errores enviados por Laravel.
export function focusFirstInvalid(container) {
    const field = container?.querySelector(
        'input[aria-invalid="true"]:not(:disabled), '
        + 'select[aria-invalid="true"]:not(:disabled), '
        + 'textarea[aria-invalid="true"]:not(:disabled)'
    );

    field?.focus();
}
