(() => {
    const editor = document.getElementById('dress-photo-editor');
    if (!editor) return;

    const fileInput = document.getElementById('dress-photo-input');
    const image = document.getElementById('dress-photo-image');
    const placeholder = document.getElementById('dress-photo-placeholder');
    const label = document.getElementById('dress-photo-preview-label');
    const reset = document.getElementById('dress-photo-reset');
    const restore = document.getElementById('dress-photo-restore');
    const currentPhoto = editor.dataset.currentPhoto || '';
    const originalPhoto = editor.dataset.originalPhoto || '';
    let objectUrl = null;

    function renderPreview(url, caption) {
        if (url) {
            image.src = url;
            image.hidden = false;
            placeholder.hidden = true;
        } else {
            image.removeAttribute('src');
            image.hidden = true;
            placeholder.hidden = false;
        }
        label.textContent = caption;
    }

    function refresh() {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }
        const reverting = Boolean(restore && restore.checked);
        fileInput.disabled = reverting;
        if (reverting) {
            fileInput.value = '';
            renderPreview(originalPhoto, 'ORIGINAL STUDIO PHOTO');
        } else if (fileInput.files.length) {
            objectUrl = URL.createObjectURL(fileInput.files[0]);
            renderPreview(objectUrl, 'NEW PHOTO · UNSAVED');
        } else {
            renderPreview(currentPhoto, 'CURRENT SAVED PHOTO');
        }
        reset.hidden = reverting || !fileInput.files.length;
    }

    fileInput.addEventListener('change', () => {
        if (restore && fileInput.files.length) restore.checked = false;
        refresh();
    });
    reset.addEventListener('click', () => {
        fileInput.value = '';
        refresh();
    });
    if (restore) restore.addEventListener('change', refresh);
    refresh();
})();
