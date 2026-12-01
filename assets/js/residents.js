/* ============================================================
   File: assets/js/residents.js
   When a household is chosen, fill in the address box for the user
   (only if the box is empty or still has the address we filled in before).
   ============================================================ */
document.addEventListener('DOMContentLoaded', function () {
    var select  = document.getElementById('household_id');
    var address = document.getElementById('address');
    if (!select || !address) {
        return;
    }
    var lastAutoFilled = '';

    select.addEventListener('change', function () {
        var option = select.options[select.selectedIndex];
        var householdAddress = option ? option.getAttribute('data-address') : '';

        if (householdAddress && (address.value.trim() === '' || address.value === lastAutoFilled)) {
            address.value = householdAddress;
            lastAutoFilled = householdAddress;
        }
    });
});
