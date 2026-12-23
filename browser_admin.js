const detailModal = document.getElementById('detailModal');
const addModal    = document.getElementById('addModal');
const toastBox    = document.getElementById('toastBox');

function showToast(msg) {
    if (!toastBox) return;
    toastBox.textContent = msg;
    toastBox.classList.add('show');
    setTimeout(() => toastBox.classList.remove('show'), 2800);
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

let activeItemData = null; // keeps track of the currently opened item

function openDetailModal(itemData) {
    activeItemData = itemData;

    // Populate header details
    document.getElementById('dmTitle').textContent = itemData.ItemName || '-';
    document.getElementById('dmLocation').textContent = '📍 ' + (itemData.LocationName || '-') + (itemData.Campus ? ' · ' + itemData.Campus : '');
    document.getElementById('dmCategory').textContent = '🏷 ' + (itemData.CategoryName || '-');
    document.getElementById('dmDescription').textContent = '📝 ' + (itemData.Description || '-');

    const imgBox = document.getElementById('dmImage');
    if (itemData.image) {
        imgBox.innerHTML = `<img src="${escapeHtml(itemData.image)}" alt="${escapeHtml(itemData.ItemName)}">`;
    } else {
        imgBox.textContent = 'No image';
    }

    const badge = document.getElementById('dmBadge');
    badge.textContent = (itemData.Status || '').toUpperCase();
    badge.className = 'status-badge ' + (itemData.statusClass || '');

    // Populate claims table
    const tbody = document.getElementById('dmClaimsBody');
    tbody.innerHTML = '';

    if (itemData.claims && itemData.claims.length > 0) {
        itemData.claims.forEach((claim, index) => {
            const tr = document.createElement('tr');
            const remarksText = (claim.Remarks && claim.Remarks.trim() !== '') ? escapeHtml(claim.Remarks) : '-';
            const status = (claim.ClaimStatus || 'Pending').toUpperCase();

            tr.innerHTML = `
                <td class="col-no">${index + 1}</td>
                <td class="col-matric">${escapeHtml(claim.MatricNo || '-')}</td>
                <td class="col-name">${escapeHtml(claim.Name || '-')}</td>
                <td class="col-remarks">${remarksText}</td>
                <td class="col-status">
                    <select class="status-select" onchange="updateClaimStatus(${Number(claim.ClaimID)}, this.value)">
                        <option value="Pending"  ${status === 'PENDING'  ? 'selected' : ''}>Pending</option>
                        <option value="Approved" ${status === 'APPROVED' ? 'selected' : ''}>Approved</option>
                        <option value="Rejected" ${status === 'REJECTED' ? 'selected' : ''}>Rejected</option>
                    </select>
                </td>
            `;
            tbody.appendChild(tr);
        });
    } else {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:#6b7280;padding:18px;">No claims yet.</td></tr>';
    }

    detailModal.style.display = 'flex';
}

function closeDetailModal() {
    if (detailModal) detailModal.style.display = 'none';
}

function openAddModal() {
    if (addModal) addModal.style.display = 'flex';
}

function closeAddModal() {
    if (addModal) addModal.style.display = 'none';
}

// Close modals when clicking outside (guarded so null won't crash)
if (detailModal) {
    detailModal.addEventListener('click', (e) => { if (e.target === detailModal) closeDetailModal(); });
}
if (addModal) {
    addModal.addEventListener('click', (e) => { if (e.target === addModal) closeAddModal(); });
}

// AJAX Claim Status Update
function updateClaimStatus(claimId, newStatus) {
    const formData = new FormData();
    formData.append('action', 'update_claim_status');
    formData.append('ClaimID', claimId);
    formData.append('ClaimStatus', newStatus);

    fetch('browser_admin_page.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);

            // Update the claim status in memory so reopening the modal remembers it
            if (activeItemData && activeItemData.claims) {
                const targetClaim = activeItemData.claims.find(c => Number(c.ClaimID) === Number(claimId));
                if (targetClaim) {
                    targetClaim.ClaimStatus = newStatus;
                }
                activeItemData.Status = data.Status.toUpperCase();
                activeItemData.statusClass = 'status-' + data.Status;
            }

            // Update the card badge and modal badge
            const cardBadge = document.getElementById('badge-' + data.ItemID);
            const modalBadge = document.getElementById('dmBadge');
            const newClass = 'status-badge status-' + data.Status;
            if (cardBadge) {
                cardBadge.textContent = data.Status.toUpperCase();
                cardBadge.className = newClass;
            }
            if (modalBadge) {
                modalBadge.textContent = data.Status.toUpperCase();
                modalBadge.className = newClass;
            }

            // Keep the card's onclick payload in sync even after closing the modal
            const cardEl = document.querySelector(`.admin-card[data-item-id="${data.ItemID}"]`);
            if (cardEl && activeItemData) {
                cardEl.onclick = () => openDetailModal(activeItemData);
            }
        } else {
            showToast(data.message || 'Update failed.');
        }
    })
    .catch(() => showToast('Network error while updating claim status.'));
}

// Live Search Filter
const searchInput = document.getElementById('adminSearchInput');
if (searchInput) {
    searchInput.addEventListener('input', function () {
        const q = this.value.toLowerCase().trim();
        document.querySelectorAll('#adminCardsGrid .admin-card').forEach(card => {
            const text = card.getAttribute('data-search') || '';
            card.style.display = text.includes(q) ? '' : 'none';
        });
    });
}