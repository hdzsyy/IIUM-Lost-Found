 // Live search across items and claimer names/matric numbers
        const adminSearchInput = document.getElementById('adminSearchInput');
        const itemBlocks = document.querySelectorAll('.admin-item-block');

        adminSearchInput.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            itemBlocks.forEach(block => {
                const haystack = block.getAttribute('data-search') || '';
                block.style.display = haystack.includes(term) ? 'block' : 'none';
            });
        });

        // Show non-blocking toast notification
        let toastTimer = null;
        function showToast(message) {
            const toast = document.getElementById('toastBox');
            toast.textContent = message;
            toast.classList.add('show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => {
                toast.classList.remove('show');
            }, 3000);
        }

        // AJAX Status Update for ACCEPT / REJECT / PENDING
        async function updateClaimStatus(claimId, newStatus) {
            try {
                const formData = new FormData();
                formData.append('action', 'update_claim_status');
                formData.append('claim_id', claimId);
                formData.append('status', newStatus);

                const response = await fetch('admin.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    // Dynamically update the parent item card color (red / yellow / green)
                    const card = document.getElementById('item-card-' + result.item_id);
                    if (card) {
                        card.classList.remove('status-unclaimed', 'status-pending', 'status-claimed');
                        card.classList.add('status-' + result.item_status);
                    }
                    showToast(result.message);
                } else {
                    showToast(result.message || 'Failed to update status.');
                }
            } catch (err) {
                showToast('Network error while saving status.');
            }
        }

        // Add Item Modal controls
        const addModal = document.getElementById('addModal');
        function openAddModal() {
            addModal.classList.add('active');
            document.getElementById('addItemName').focus();
        }
        function closeAddModal() {
            addModal.classList.remove('active');
        }
        addModal.addEventListener('click', function (e) {
            if (e.target === addModal) {
                closeAddModal();
            }
        });