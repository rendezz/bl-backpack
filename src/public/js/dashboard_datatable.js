var dashboard_datatables = [];

$('.dashboard-datatable').each(function () {
    let datatable = $(this);
    let columns = [];
    let order = [];

    datatable.find('thead > tr > th').each(function (index) {
        let col = $(this);
        columns.push({
            data: (col.data('key') ?? null),
            defaultContent: col.data('default') ?? '',
            orderable: col.data('orderable') ?? true,
            visible: col.data('visible') ?? true,
            render: col.data('render') ? window[col.data('render')] : null,
        });
        if(col.data('order')) {
            order.push([index,col.data('order-direction') ?? 'desc']);
        }
    });

    let dt = dashboard_datatables[datatable.attr('id')] = {
        dt: datatable.DataTable({
            processing: true,
            serverSide: true,
            stateSave: true,
            order: order,
            dom: "<'row'<'col-sm-4'f><'col-sm-4'i><'col-sm-4'p>>" +
                "<'row'<'col-sm-12'tr>>" +
                "<'row'<'col-sm-6'l><'col-sm-6'p>>",
            //searchDelay: 1000,
            ajax: {
                url: datatable.data('url'),
                dataSrc: function (json) {
                    let data = json.data;
                    if (datatable.data('fn-data')) {
                        let fn = window[datatable.data('fn-data')];
                        if (fn) {
                            data = fn(json) ?? data;
                        }
                    }
                    return data;
                }
            },
            columns: columns,
        }),
        timeout: null
    };

    $('.dataTables_filter').addClass('float-left');
    $('.dataTables_info').addClass('text-center');
    datatable.on('draw.dt', function () {
        if(dt.dt.timeout != null) {
            clearTimeout(dt.dt.timeout);
            dt.dt.timeout = null;
        }
        dt.dt.timeout = setTimeout(function () {
            dt.dt.timeout = null;
            dt.dt.ajax.reload(null,false);
        }, 60000)
    });
});
