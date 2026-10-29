function bs4() {
    return bootstrap.Tooltip.VERSION.startsWith("4");
}

function bs5() {
    return bootstrap.Tooltip.VERSION.startsWith("5");
}

function bg() {
    return bs4() ? "badge" : "bg";
}

/**
 * Function to work through all the fields with the data copy class and add the even handlers
 */
function initDataCopiableFields() {
    $('.data-copy').each(function () {
        $(this).on('click', async function (e) {
            e.stopPropagation();
            // copyText($(this).attr('data-copy'));
            await navigator.clipboard.writeText($(this).attr('data-copy'));
        });
    });
}

/**
 * The actual copy command
 * @param text
 */
// function copyText(text) {
//     el = document.createElement('textarea');
//     el.value = text;
//     el.setAttribute('readonly', '');
//     el.style.position = 'absolute';
//     el.style.left = '-9999px';
//     document.body.appendChild(el);
//     el.select();
//     document.execCommand('copy');
//     document.body.removeChild(el);
// }

function initTooltips() {
    $("[data-bs-toggle=tooltip]").tooltip();
}


function moveModalsToHolder(modal_type) {
    let holder_id = 'modal_holder-' + modal_type;
    if ($('#' + holder_id).length === 0) {
        $('#modal_holder').prepend('<div id="' + holder_id + '"></div>');
    } else {
        $('#' + holder_id).empty();
    }
    // move them all into the holder
    $('div[id^="modal-' + modal_type + '"]').each(function () {
        $(this).appendTo($('#' + holder_id));
    });
}

function bl_escape(value) {
    return $('<div/>').text(value ?? "").html();
}

function bl_data_get(key, data) {
    return key.split('.').reduce((a, b) => a ? a[b] : null, data);
}

function bl_simple_template(string, data) {
    return string?.replace(/\{(.*?)\}/g, (match, key) => {
        return bl_data_get(key, data) ?? "";
    });
}

function onCrudTablesDraw(callback) {
    if (window.crud?.tables) {
        $.each(window.crud?.tables ?? [], function (key, table) {
            table.on('draw.dt', function () {
                callback(table);
            });
        });
    } else {
        window.crud?.table?.on('draw.dt', function () {
            callback(window.crud.table);
        });
    }
}

$(function () {
    // Load the tooltips
    initTooltips();
    // Init Copiable fields
    initDataCopiableFields();
    // this is a workaround for select2 not opening when the select2-selection is focused (which happens when tabbing through the form)
    setTimeout(function () {
        // in a timeout because select2's must be initialized.
        $('.select2-selection').on('focus', function (e) {
            $(this).closest('.select2')?.prev()?.select2('open');
        });
    }, 500);
});
