function showForm(type) {
    const modal = document.getElementById('report-modal');
    const title = document.getElementById('form-title');
    const typeInput = document.getElementById('itemTypeInput');
    const dateLostGroup = document.getElementById('dateLostGroup');
    const dateFoundGroup = document.getElementById('dateFoundGroup');
    const dateLostInput = document.getElementById('dateLostInput');
    const dateFoundInput = document.getElementById('dateFoundInput');

    // Show modal using flex
    modal.style.display = 'flex';

    if (type === 'lost') {
        title.innerText = "Report a Lost Item";
        typeInput.value = "Lost";
        dateLostGroup.style.display = 'block';
        dateLostInput.required = true;
        dateFoundGroup.style.display = 'none';
        dateFoundInput.required = false;
        dateFoundInput.value = "";
    } else {
        title.innerText = "Report a Found Item";
        typeInput.value = "Found";
        dateFoundGroup.style.display = 'block';
        dateFoundInput.required = true;
        dateLostGroup.style.display = 'none';
        dateLostInput.required = false;
        dateLostInput.value = "";
    }
}

function hideForm() {
    const modal = document.getElementById('report-modal');
    modal.style.display = 'none';
}