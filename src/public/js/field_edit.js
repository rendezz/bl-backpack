function setOptions(select, options, field_id, nullable) {
    select.empty();
    if(nullable) {
        select.append(new Option("-", null));
    }
    $.each(options, function (index, option) {
        select.append(new Option(option.text, option.value, false, option.value == field_id));
    });
    select.trigger('change');
    // focus the caret in the textbox
    setTimeout(() => {
        select.select2('open');
        select.data('select2').dropdown.$search.get(0).focus();
    }, 50);
}

$(function () {
    $('#crudTable').on('draw.dt', function () {
        $('.field_edit').on('show.bs.dropdown', function () {
            let field_edit = $(this);
            let nullable = field_edit.data('nullable');
            let options = field_edit.data('options');
            let field_id = field_edit.data('fieldId');
            let field = field_edit.data('field');
            let entry_id = field_edit.data('entryId');
            let dropdown_menu = field_edit.find('.dropdown-menu');
            let select = dropdown_menu.find('select');
            if (!select.hasClass('select2-hidden-accessible')) {
                // only create the select2 once
                select.select2({
                    allowClear: true,
                    closeOnSelect: false,
                    theme: "bootstrap",
                    dropdownParent: select.parent('.form-group'),
                    placeholder: "",
                }).on('select2:unselecting', function (e) {
                    //
                    select.val(null)
                    field_edit.removeClass("active");
                    dropdown_menu.removeClass("show");

                    // e.stopPropagation();
                    // return false;
                }).on('select2:select', function (e) {
                    field_edit.removeClass("active");
                    dropdown_menu.removeClass("show");
                // }).on('change', function(e) {
                    let value = $(this).val();
                    if(value === "null") {
                        value = null;
                    }
                    if(value) {
                        field_edit.find('.data-field-null').hide();
                    }
                    let prev_text= field_edit.find('.data-field-display').text();
                    let prev_id= field_id;
                    let display_value = $(this).find('option:selected').text();
                    if(display_value == '-') {
                        field_edit.find('.data-field-display').text("");
                        field_edit.find('.data-field-null').show();
                    } else {
                        field_edit.find('.data-field-display').text(display_value);
                        field_edit.data('fieldId',value);
                        field_edit.attr('data-field-id',value);
                    }
                    // console.log(`Change ${field_id} to ${value}`);
                    // if (value != field_id) {
                        // we need to update
                        field_edit.find('.update_success').hide();
                        field_edit.find('.update_error').hide();
                        field_edit.find(".update_spinner").show();
                        $.ajax({
                            url: window.location.pathname + `/${entry_id}/field_update`,
                            dataType: 'json',
                            method: 'POST',
                            data: {
                                'field': field,
                                [field]: value
                            },
                            success: function (data) {
                                field_edit.find('.update_success').show();
                                field_edit.closest('tr').find('.field_edit').each(function() {
                                    let update_field_edit = $(this);
                                    let update_field_value_key = update_field_edit.data('updateFieldValue');
                                    let update_field_id_key = update_field_edit.data('updateFieldId');
                                    if(update_field_id_key) {
                                        let id = update_field_id_key.split('.').reduce((a,b) => a ? a[b] : null,data);
                                        // I want these to be both the same (in sync)
                                        update_field_edit.attr('data-field-id',id);
                                        update_field_edit.data('fieldId',id);
                                    }
                                    if(update_field_value_key) {
                                        let value = update_field_value_key.split('.').reduce((a,b) => a ? a[b] : null,data);
                                        update_field_edit.find('.data-field-display').text(value);
                                        // console.log(`Value is ${value}`);
                                        if(!value) {
                                            // console.log(`showing null selector`);
                                            // set the null selector
                                            update_field_edit.find('.data-field-null').show();
                                        }
                                    }
                                    let update_url = update_field_edit.data('updateUrl');
                                    if(update_url) {
                                        update_field_edit.find('a.data-field-display').attr('href',update_url.replace(/\{(.*?)\}/g, (match, key) => {
                                            return key.split('.').reduce((a,b) => a ? a[b] : null,data);
                                        }));
                                    }
                                    let update_tooltip = update_field_edit.data('updateTooltip');
                                    if(update_tooltip) {
                                        update_field_edit.find('a.data-field-display').attr('data-original-title',update_tooltip.replace(/\{(.*?)\}/g, (match, key) => {
                                            return key.split('.').reduce((a,b) => a ? a[b] : null,data);
                                        }));
                                    }
                                });
                            },
                            error: function(data) {
                                field_edit.find('.update_error').show();
                                // lets reset our original values
                                field_edit.find('.data-field-display').text(prev_text);
                                field_edit.data('fieldId',prev_id);
                                field_edit.attr('data-field-id',prev_id);
                            },
                            complete: function() {
                                field_edit.find(".update_spinner").hide();
                                setTimeout(function() {
                                    // field_edit.find('.update_error').hide();
                                    field_edit.find('.update_success').hide();
                                },5000);
                            }
                        })
                    // }
                });
            }


            // now lets populate options
            if (typeof options == 'string') {
                let fn = window[options];
                if (typeof fn == 'function') {
                    // call the method with the success function
                    fn(field_edit, function (options) {
                        setOptions(select, options, field_id, nullable);
                    });
                } else {
                    options = fn;
                }
            }
            // if we got an array out then process it
            if (Array.isArray(options)) {
                setOptions(select, options, field_id, nullable);
            }
        });
    })
});
