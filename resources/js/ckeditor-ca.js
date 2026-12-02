import {
    ClassicEditor,
    Essentials,
    Paragraph,
    Bold,
    Italic,
    Underline,
    Heading,
    Link,
    List,
    BlockQuote,
    Table,
    TableToolbar,
    Image,
    ImageUpload,
    ImageToolbar,
    ImageResize,
    SimpleUploadAdapter,
    Undo,
} from 'ckeditor5';
import 'ckeditor5/ckeditor5.css';

document.addEventListener('DOMContentLoaded', () => {
    const textarea = document.getElementById('purpose_ckeditor');
    const form = document.getElementById('ca-create-form');
    const fileInput = document.getElementById('ca_attachment_input');
    const projectNameInput = document.getElementById('project_name_input');
    const filePreviewName = document.getElementById('ca_attachment_name');
    const purposeError = document.getElementById('purpose_ckeditor_error');

    // Sinkronisasi otomatis: Nama file yang dipilih mengisi Nama Proyek
    if (fileInput && projectNameInput) {
        fileInput.addEventListener('change', () => {
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                if (filePreviewName) {
                    filePreviewName.textContent = '';
                }
                return;
            }

            const baseName = file.name.replace(/\.[^/.]+$/, '').trim();
            if (baseName) {
                projectNameInput.value = baseName;
            }

            if (filePreviewName) {
                const sizeKb = (file.size / 1024).toFixed(1);
                filePreviewName.textContent = `File terpilih: ${file.name} (${sizeKb} KB)`;
            }
        });
    }

    if (!textarea) {
        return;
    }

    const uploadUrl = textarea.dataset.uploadUrl || '';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    ClassicEditor.create(textarea, {
        licenseKey: 'GPL',
        plugins: [
            Essentials,
            Paragraph,
            Bold,
            Italic,
            Underline,
            Heading,
            Link,
            List,
            BlockQuote,
            Table,
            TableToolbar,
            Image,
            ImageUpload,
            ImageToolbar,
            ImageResize,
            SimpleUploadAdapter,
            Undo,
        ],
        toolbar: [
            'heading',
            '|',
            'bold',
            'italic',
            'underline',
            'link',
            '|',
            'bulletedList',
            'numberedList',
            'blockQuote',
            'insertTable',
            'uploadImage',
            '|',
            'undo',
            'redo',
        ],
        table: {
            contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'],
        },
        image: {
            toolbar: ['imageTextAlternative', '|', 'resizeImage'],
        },
        simpleUpload: uploadUrl
            ? {
                  uploadUrl,
                  headers: {
                      'X-CSRF-TOKEN': csrfToken,
                      Accept: 'application/json',
                  },
              }
            : undefined,
        placeholder: 'Jelaskan tujuan proyek, rincian rencana operasional, atau tempel gambar pendukung di sini...',
    })
        .then((editor) => {
            const syncData = () => {
                textarea.value = editor.getData();
            };

            editor.model.document.on('change:data', () => {
                syncData();
                if (purposeError) {
                    purposeError.classList.add('hidden');
                }
            });

            if (form) {
                form.addEventListener('submit', (event) => {
                    syncData();
                    const plainText = editor.getData().replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
                    const hasImage = /<img\b/i.test(editor.getData());

                    if (!plainText && !hasImage) {
                        event.preventDefault();
                        if (purposeError) {
                            purposeError.classList.remove('hidden');
                        }
                        editor.editing.view.focus();
                    }
                });
            }
        })
        .catch((error) => {
            console.error('CKEditor 5 gagal dimuat:', error);
        });
});
