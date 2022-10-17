function initBasenameGenerators() {
    $("[data-toggle=basename]").each(function () {
        let basename = $(this);
        let generateFromFieldName = basename.data('generate-from');
        let maxLength = Math.max(basename.data('max-length'),32);
        let noDash = basename.data('no-dash') ?? 'false';
        if (generateFromFieldName) {
            let generateFromField = $('input[name=' + generateFromFieldName + ']');
            generateFromField?.on('keyup', function (e) {
                basename.val(transformToBasename(generateFromField.val(), maxLength, noDash));
            });
        }
    });
}

function transformToBasename(text, maxLength, noDash) {
    return text.replace(/(_| |-)+/g, noDash ? '' : '-')
        .replace(/[^\w-]/g, '')
        .replace(/[0-9\-]+$/, '')
        .replace(/^[0-9\-]+/, '')
        .toLowerCase().substring(0, maxLength)
        .replace(/[0-9\-]+$/, '')
        ;
}

$(function () {
    initBasenameGenerators();
});

