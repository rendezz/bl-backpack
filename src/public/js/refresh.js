$(function () {
    refreshIssues($('#filter_refresh').val(), skip = true);
    $('#filter_refresh').on('change', function () {
        refreshIssues($('#filter_refresh').val());
    });
});

var nextRefreshTimer;

function refreshIssues(timeout, skip = false) {
    clearTimeout(nextRefreshTimer);
    if (timeout > 0) {
        if (!skip) {
            // console.log('Refreshing issues... Next refresh in ' + timeout + ' seconds');
            $('#crudTable').DataTable().ajax.reload();
        } else {
            console.log('Auto Refresh in ' + timeout + ' seconds');
        }
        nextRefreshTimer = setTimeout(() => refreshIssues(timeout), timeout * 1000);
    } else {
        console.log('Auto-refresh is disabled: ' + timeout);
    }
}
