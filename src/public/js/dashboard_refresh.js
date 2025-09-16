function refresh_dashboard_on_change() {
    // check if last_updated_at has changed
    $.get('last_updated_at', function(data) {
        if (last_updated_at === null) {
            set_last_updated_at(data.last_updated_at);
        } else if (last_updated_at !== data.last_updated_at) {
            // reload the page
            location.reload();
        }
    });
}

var last_updated_at = null;
function set_last_updated_at(date) {
    last_updated_at = date;
}

$(function() {
    refresh_dashboard_on_change();
    // run refresh check every 10 seconds
    setInterval(refresh_dashboard_on_change, 10000);
});
