document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile Sidebar Toggle
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('clauseSidebar');
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', () => {
            sidebar.classList.toggle('show');
        });
    }

    // 2. Activate Bootstrap Tab from URL Hash (e.g., #obligations-tab or #signature-tab)
    if (window.location.hash) {
        const trigger = document.querySelector(`button[data-bs-target="${window.location.hash}"], a[href="${window.location.hash}"]`);
        if (trigger && window.bootstrap) {
            const tab = new bootstrap.Tab(trigger);
            tab.show();
        }
    }

    // 3. Clause Filtering & Side-by-Side Toggle on Contract Show Page
    const riskFilter = document.getElementById('clauseRiskFilter');
    const categoryFilter = document.getElementById('clauseCategoryFilter');
    const ambiguousOnly = document.getElementById('clauseAmbiguousOnly');
    const viewModeToggle = document.getElementById('sideBySideToggle');
    const clauseCards = document.querySelectorAll('.clause-item-card');
    const visibleCountEl = document.getElementById('visibleClauseCount');

    function applyClauseFilters() {
        if (!clauseCards.length) return;
        const selectedRisk = riskFilter ? riskFilter.value : 'ALL';
        const selectedCategory = categoryFilter ? categoryFilter.value : 'ALL';
        const onlyAmbiguous = ambiguousOnly ? ambiguousOnly.checked : false;
        let visible = 0;

        clauseCards.forEach((card) => {
            const cardRisk = card.dataset.risk || '';
            const cardCat = card.dataset.category || '';
            const cardAmb = card.dataset.ambiguous === '1';

            const matchesRisk = selectedRisk === 'ALL' || cardRisk === selectedRisk;
            const matchesCat = selectedCategory === 'ALL' || cardCat === selectedCategory;
            const matchesAmb = !onlyAmbiguous || cardAmb;

            if (matchesRisk && matchesCat && matchesAmb) {
                card.classList.remove('d-none');
                visible++;
            } else {
                card.classList.add('d-none');
            }
        });

        if (visibleCountEl) {
            visibleCountEl.textContent = visible;
        }
    }

    if (riskFilter) riskFilter.addEventListener('change', applyClauseFilters);
    if (categoryFilter) categoryFilter.addEventListener('change', applyClauseFilters);
    if (ambiguousOnly) ambiguousOnly.addEventListener('change', applyClauseFilters);

    if (viewModeToggle) {
        viewModeToggle.addEventListener('change', () => {
            const sideBySide = viewModeToggle.checked;
            document.querySelectorAll('.clause-split-col').forEach((col) => {
                if (sideBySide) {
                    col.classList.remove('col-12');
                    col.classList.add('col-lg-6');
                } else {
                    col.classList.remove('col-lg-6');
                    col.classList.add('col-12');
                }
            });
        });
    }

    // 4. Upload Dropzone Interactive File Picker
    const dropzone = document.getElementById('contractDropzone');
    const fileInput = document.getElementById('contract_file');
    const fileLabel = document.getElementById('selectedFileName');

    if (dropzone && fileInput) {
        dropzone.addEventListener('click', () => fileInput.click());

        fileInput.addEventListener('change', () => {
            if (fileInput.files.length > 0 && fileLabel) {
                const file = fileInput.files[0];
                const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
                fileLabel.innerHTML = `<i class="bi bi-file-earmark-check text-success me-1"></i> <strong>${file.name}</strong> (${sizeMb} MB)`;
            }
        });

        ['dragenter', 'dragover'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.add('dragover');
            });
        });

        ['dragleave', 'drop'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.remove('dragover');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                fileInput.dispatchEvent(new Event('change'));
            }
        });
    }

    // 5. Upload Form Loading Indicator
    const uploadForm = document.getElementById('contractUploadForm');
    if (uploadForm) {
        uploadForm.addEventListener('submit', () => {
            const btn = document.getElementById('uploadSubmitBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Extracting & Running AI Risk Analysis...';
            }
        });
    }
});
