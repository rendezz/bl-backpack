

function initBasenameGenerators() {
    $("[data-toggle=basename]").each(function(){
        let basename = $(this);
        let generateFromFieldName = basename.data('generate-from');
        if(generateFromFieldName) {
            let generateFromField = $('input[name=' + generateFromFieldName + ']');
            generateFromField?.on('keyup', function (e) {
                basename.val(transformToBasename(generateFromField.val()));
            });
        }
    });
}

function transformToBasename(text){
    return text.replace(/(_| )/g,'-')
        .replace(/[^\w-]/g,'')
        .replace(/[0-9\-]+$/,'')
        .replace(/^[0-9\-]+/,'')
        .toLowerCase();
}

$(function() {
    initBasenameGenerators();
});

