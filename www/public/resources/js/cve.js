/**
 *  Event: print all the vulnerabilities of the hosts, or only those with a fix available
 */
$(document).on('click', '.cves-filter-btn', function () {
    mycookie.set('tables/cves/list/fixable', $(this).attr('fixable'), 1);
    mycookie.set('tables/cves/list/offset', 0, 1);
    mytable.reload('cves/list', 0);
});

/**
 *  Event: print only the vulnerabilities of the hosts of a severity, clicking again on the active severity removes the filter
 */
$(document).on('click', '.cves-level-btn', function () {
    const level = $(this).attr('level');

    if (mycookie.get('tables/cves/list/level') == level) {
        mycookie.delete('tables/cves/list/level');
    } else {
        mycookie.set('tables/cves/list/level', level, 1);
    }

    mycookie.set('tables/cves/list/offset', 0, 1);
    mytable.reload('cves/list', 0);
});

/**
 *  Event: debounced search in the vulnerabilities of the hosts
 */
var cvesSearchTimeout = null;
$(document).on('input', '#cves-search', function () {
    var search = $(this).val();

    clearTimeout(cvesSearchTimeout);
    cvesSearchTimeout = setTimeout(function () {
        mycookie.set('tables/cves/list/search', search, 1);
        mycookie.set('tables/cves/list/offset', 0, 1);
        mytable.reload('cves/list', 0);
    }, 300);
});

/**
 *  Event: show / hide the references of a vulnerability exceeding the limit
 */
$(document).on('click', '.cve-references-more-btn', function () {
    const hidden = $('.cve-reference-hidden');

    // If references are hidden then show them
    if (hidden.first().hasClass('hide')) {
        hidden.removeClass('hide');
        $(this).text('Show less');
        return;
    }

    hidden.addClass('hide');
    $(this).text($(this).attr('more'));
});
