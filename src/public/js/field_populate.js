

function addPopulateSelect2FromSelect2(sourceSelectOrFilterName, destinationSelectOrFilterName, url_fn, options = {}) {
    let sourceSelect = sourceSelectOrFilterName;
    let sourceFilterName = sourceSelectOrFilterName;
    if(typeof sourceSelectOrFilterName === 'string') {
        sourceSelect = $(`.navbar-filters li[filter-name=${sourceSelectOrFilterName}] select`);
    } else {
        sourceFilterName = sourceSelect.closest('li').attr('filter-name');
    }
    let destinationSelect = destinationSelectOrFilterName;
    let destinationFilterName = destinationSelectOrFilterName;
    if(typeof destinationSelectOrFilterName === 'string') {
        destinationSelect = $(`.navbar-filters li[filter-name=${destinationSelectOrFilterName}] select`);
    } else {
        destinationFilterName = destinationSelect.closest('li').attr('filter-name');
    }
    sourceSelect.on('select2:clear',function() {
        destinationSelect.empty();
    });
    sourceSelect.on('select2:select',function() {
        let value = $(this).find(':selected').val();
        destinationSelect.empty();
        // destinationSelect.select2("val","");
        // destinationSelect.trigger('select2:clear');
        $(`.navbar-filters li[filter-name=${destinationFilterName}]`).trigger('filter:clear');
        updateDatatablesOnFilterChange(destinationFilterName,null, true)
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
