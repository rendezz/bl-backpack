
let row = $(this).find('tr').each(function() {
    let tr = $(this);
    let id = $(this).find('td span[record-id]').attr('record-id');
    let cells = $(this).find('td');
    // for every cell but the last one
    for(let i = 0; i < cells.length - 1; i++) {
        $(cells[i]).on('click',{!! $function !!});
        $(cells[i]).css('cursor', 'pointer');
    }
});
