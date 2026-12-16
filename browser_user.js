 // Live search filtering on cards
        const searchInput = document.getElementById('liveSearchInput');
        const cards = document.querySelectorAll('.item-card');

        searchInput.addEventListener('input', function () {
            const term = this.value.trim().toLowerCase();
            cards.forEach(card => {
                const haystack = card.getAttribute('data-search') || '';
                card.style.display = haystack.includes(term) ? 'flex' : 'none';
            });
        });

        // Claim modal controls
        const claimModal = document.getElementById('claimModal');
        const modalItemId = document.getElementById('modalItemId');
        const modalItemName = document.getElementById('modalItemName');

        function openClaimModal(itemId, itemName) {
            modalItemId.value = itemId;
            modalItemName.textContent = 'Requesting claim for: ' + itemName;
            claimModal.classList.add('active');
            document.getElementById('matricNo').focus();
        }

        function closeClaimModal() {
            claimModal.classList.remove('active');
        }

        // Close modal when clicking outside the card
        claimModal.addEventListener('click', function (e) {
            if (e.target === claimModal) {
                closeClaimModal();
            }
        });