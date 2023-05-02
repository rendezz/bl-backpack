
$(document).ready(function() {
    fm_apply({!! json_encode($fields, JSON_HEX_TAG | JSON_PRETTY_PRINT) !!})
});
