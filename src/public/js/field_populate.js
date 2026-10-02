

function addPopulateSelect2FromSelect2(sourceSelectOrFilterName, destinationSelectOrFilterName, url_fn, options = {}) {
    let sourceSelect = sourceSelectOrFilterName;
    let sourceFilterName = sourceSelectOrFilterName;
    let type = 'select';
    if(typeof sourceSelectOrFilterName === 'string') {
        sourceSelect = $(`.navbar-filters li[filter-name=${sourceSelectOrFilterName}] select`);
        type = 'filter';
    } else {
        sourceFilterName = sourceSelect.closest('li').attr('filter-name');
        if(sourceFilterName) {
            type = 'filter';
        } else {
            type = 'select';
        }
    }
    let destinationSelect = destinationSelectOrFilterName;
    let destinationFilterName = destinationSelectOrFilterName;
    if(typeof destinationSelectOrFilterName === 'string') {
        destinationSelect = $(`.navbar-filters li[filter-name=${destinationSelectOrFilterName}] select`);
        type = 'filter';
    } else {
        destinationFilterName = destinationSelect.closest('li').attr('filter-name');
        if(destinationFilterName) {
            type = 'filter';
        } else {
            type = 'select';
        }
    }
    // console.log(`type is ${type}, sourceFilterName is ${sourceFilterName}, destinationFilterName is ${destinationFilterName}`);
    sourceSelect.on('select2:clear',function() {
        destinationSelect.empty();
    });
    sourceSelect.on('select2:select',function() {
        let value = $(this).find(':selected').val();
        destinationSelect.empty();
        // destinationSelect.select2("val","");
        // destinationSelect.trigger('select2:clear');
        if(type == 'filter') {
            $(`.navbar-filters li[filter-name=${destinationFilterName}]`).trigger('filter:clear');
            updateDatatablesOnFilterChange(destinationFilterName, null, true)
        } else {
            destinationSelect.val(null);
        }
        $.ajax({
            url: url_fn(value),
            method: options['method'] || 'GET',
            dataType: 'json',
            success: function(data) {
                if(options.prepend_null) {
                    destinationSelect.append(new Option(options.null_text,null));
                }
                // handle both key/value and array of objects response types
                if (Array.isArray(data)) {
                    $.each(data, (index,item) => {
                        destinationSelect.append(new Option(item.text ?? item.name, item.id));
                    });
                } else if (typeof data.data === 'object') {
                    // Assuming data.data is an object with key-value pairs
                    $.each(data.data, function(value, text) {
                        destinationSelect.append(new Option(text, value));
                    });
                }
                $.each(data.data, function(value,text) {
                    destinationSelect.append(new Option(text,value));
                })
                if(options.append_null) {
                    destinationSelect.append(new Option(options.null_text,null));
                }
                if(options.cleared) {
                    destinationSelect.val(null);
                }
                destinationSelect.trigger('change');
                destinationSelect.trigger('select2:select');
            }
        })
    });
}
