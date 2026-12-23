/**
 *  Event: Search hosts on 'kernel' mouse hover
 */
$(document).on('mouseenter',".hosts-charts-list-label[chart-type=kernel]",function (e) {
    const kernel = $(this).attr('kernel');

    // Print tooltip loading
    mytooltip.loading(e);

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'get-by-kernel',
        // Data:
        {
            kernel: kernel
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        if (empty(kernel)) {
            var content = '<p class="margin-bottom-10">Hosts with unknown kernel</p>';
        } else {
            var content = '<p class="margin-bottom-10">Hosts with kernel <code>' + kernel + '</code></p>';
        }

        hosts = jQuery.parseJSON(jsonValue.message);

        /**
         *  Loop through each host
         */
        hosts.forEach(obj => {
            Object.entries(obj).forEach(([key, value]) => {
                if (key == 'Id') {
                    id = value;
                }
                if (key == 'Hostname') {
                    hostname = value;
                }
                if (key == 'Ip') {
                    ip = value;
                }
                if (key == 'Os') {
                    os = value;
                }
                if (key == 'Os_family') {
                    os_family = value;
                }
            });

            content += '<div class="flex align-item-center column-gap-10 div-generic-blue margin-bottom-0">';
            content += '<div>' + printOsIcon(os, os_family) + '</div>';
            content += '<div class="flex flex-direction-column row-gap-4">';
            content += '<span class="copy"><a href="/host/' + id + '" target="_blank" rel="noopener noreferrer">' + hostname + '</a></span>';
            content += '<span class="copy font-size-12 lowopacity-cst">' + ip + '</span>';
            content += '</div></div>';
        });

        // Print tooltip
        mytooltip.print(content, e);
    });
});

/**
 *  Event: Search hosts on 'profile' mouse hover
 */
$(document).on('mouseenter',".hosts-charts-list-label[chart-type=profile]",function (e) {
    const profile = $(this).attr('profile');

    // Print tooltip loading
    mytooltip.loading(e);

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'get-by-profile',
        // Data:
        {
            profile: profile
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        if (empty(profile)) {
            var content = '<p class="margin-bottom-10">Hosts with unknown profile</p>';
        } else {
            var content = '<p class="margin-bottom-10">Hosts with profile <code>' + profile + '</code></p>';
        }

        hosts = jQuery.parseJSON(jsonValue.message);

        /**
         *  Loop through each host
         */
        hosts.forEach(obj => {
            Object.entries(obj).forEach(([key, value]) => {
                if (key == 'Id') {
                    id = value;
                }
                if (key == 'Hostname') {
                    hostname = value;
                }
                if (key == 'Ip') {
                    ip = value;
                }
                if (key == 'Os') {
                    os = value;
                }
                if (key == 'Os_family') {
                    os_family = value;
                }
            });

            content += '<div class="flex align-item-center column-gap-10 div-generic-blue margin-bottom-0">';
            content += '<div>' + printOsIcon(os, os_family) + '</div>';
            content += '<div class="flex flex-direction-column row-gap-4">';
            content += '<span class="copy"><a href="/host/' + id + '" target="_blank" rel="noopener noreferrer">' + hostname + '</a></span>';
            content += '<span class="copy font-size-12 lowopacity-cst">' + ip + '</span>';
            content += '</div></div>';
        });

        // Print tooltip
        mytooltip.print(content, e);
    });
});

/**
 *  Event: Create new group
 */
$(document).on('submit','form#new-group',function (e) {
    e.preventDefault();

    ajaxRequest(
        // Controller:
        'group',
        // Action:
        'new',
        // Data:
        {
            name: $(this).find('input[name="group-name"]').val(),
            type: 'host'
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        // Reload hosts list
        mycontainer.reload('hosts/list');
        // Reload group panel
        mypanel.reload('hosts/groups/list');
    });

    return false;
});

/**
 *  Event: Print group configuration div
 */
$(document).on('click','.group-config-btn',function () {
    slide('.group-config-div[group-id="' + $(this).attr('group-id') + '"]');
});

/**
 *  Event: Edit group
 */
$(document).on('submit','.group-form',function (e) {
    e.preventDefault();

    /**
     *  Retrieve group name (from <form>) and hosts list (from <select>)
     */
    var id = $(this).attr('group-id');
    var name = $(this).find('.group-name-input[group-id="' + id + '"]').val();
    var hostsId = $(this).find('select.group-hosts-list[group-id="' + id + '"]').val();

    ajaxRequest(
        // Controller:
        'group',
        // Action:
        'edit',
        // Data:
        {
            id: id,
            name: name,
            data: hostsId,
            icon: $(this).find('input.group-icon-input').val(),
            type: 'host'
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        // Reload hosts list
        mycontainer.reload('hosts/list');
        // Reload group panel
        mypanel.reload('hosts/groups/list');
    });

    return false;
});

/**
 * Execute an action on selected hosts
 * @param {*} action
 * @param {*} hosts
 */
function executeAction(action, hosts)
{
    ajaxRequest(
        // Controller:
        'host/execute',
        // Action:
        'action',
        // Data:
        {
            exec: action,
            hosts: hosts
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        // Reload containers
        mycontainer.reload('hosts/list');
        mycontainer.reload('host/requests');
        mycontainer.reload('host/history');
    });
}

/**
 *  Event: show/hide the list of packages available on the host
 */
$(document).on('click','#available-packages-btn',function () {
    $('#available-packages-switch').prop('checked', true);
    $("#installed-packages-div").addClass('hide');
    $("#available-packages-div").removeClass('hide');
});

/**
 *  Event: show/hide the inventory of packages installed on the host
 */
$(document).on('click','#installed-packages-btn',function () {
    $('#installed-packages-switch').prop('checked', true);
    $("#available-packages-div").addClass('hide');
    $("#packagesContainerLoader").show();
    $("#installed-packages-div").removeClass('hide');
    setTimeout(function () {
        $("#packagesContainerLoader").hide();
    },100);
});

/**
 *  Event: debounced search in the inventoried packages list
 */
var installedPackagesSearchTimeout = null;
$(document).on('input', '#installed-packages-search', function () {
    var search = $(this).val();

    clearTimeout(installedPackagesSearchTimeout);
    installedPackagesSearchTimeout = setTimeout(function () {
        mycookie.set('tables/host/installed-packages/search', search, 1);
        mycookie.set('tables/host/installed-packages/offset', 0, 1);
        mytable.reload('host/installed-packages', 0);
    }, 300);
});

/**
 *  Event: print all the packages installed on the host, or only the vulnerable ones (removes the high or critical filter)
 */
$(document).on('click', '.installed-packages-filter-btn', function () {
    mycookie.set('tables/host/installed-packages/vulnerable', $(this).attr('vulnerable'), 1);
    mycookie.delete('tables/host/installed-packages/high');
    mycookie.set('tables/host/installed-packages/offset', 0, 1);
    mytable.reload('host/installed-packages', 0);
});

/**
 *  Event: print only the packages installed with a high or critical vulnerability, clicking again removes the filter
 */
$(document).on('click', '.installed-packages-high-btn', function () {
    if (mycookie.get('tables/host/installed-packages/high') == 'true') {
        mycookie.delete('tables/host/installed-packages/high');
    } else {
        mycookie.set('tables/host/installed-packages/high', 'true', 1);
    }

    mycookie.set('tables/host/installed-packages/offset', 0, 1);
    mytable.reload('host/installed-packages', 0);
});

/**
 *  Event: debounced search in the available packages updates
 */
var availablePackagesSearchTimeout = null;
$(document).on('input', '#available-packages-search', function () {
    var search = $(this).val();

    clearTimeout(availablePackagesSearchTimeout);
    availablePackagesSearchTimeout = setTimeout(function () {
        mycookie.set('tables/host/available-packages/search', search, 1);
        mycookie.set('tables/host/available-packages/offset', 0, 1);
        mytable.reload('host/available-packages', 0);
    }, 300);
});

/**
 *  Event: print only the security updates, the regular updates or the updates fixing vulnerabilities, clicking again on the
 *  active filter removes it
 */
$(document).on('click', '.available-packages-filter-btn', function () {
    const filter = $(this).attr('filter');

    if (mycookie.get('tables/host/available-packages/filter') == filter) {
        mycookie.delete('tables/host/available-packages/filter');
    } else {
        mycookie.set('tables/host/available-packages/filter', filter, 1);
    }

    mycookie.set('tables/host/available-packages/offset', 0, 1);
    mytable.reload('host/available-packages', 0);
});

/**
 *  Event: print all the vulnerabilities of a package (package vulnerabilities window) in the vulnerabilities of the host
 */
$(document).on('click', '.host-package-vulnerabilities-btn', function (e) {
    e.preventDefault();

    const packageName = $(this).attr('package');
    const container = $('.reloadable-container[container="host/vulnerabilities"]');

    if (container.length == 0) {
        return;
    }

    $('.modal-window-container').remove();

    // Search the package in all the vulnerabilities of the host
    $('#host-vulnerabilities-search').val(packageName);
    $('#host-vulnerabilities-all-switch').prop('checked', true);
    mycookie.set('tables/host/vulnerabilities/search', packageName, 1);
    mycookie.set('tables/host/vulnerabilities/fixable', 'false', 1);
    mycookie.delete('tables/host/vulnerabilities/level');
    mycookie.delete('tables/host/vulnerabilities/state');
    mycookie.set('tables/host/vulnerabilities/offset', 0, 1);

    mytable.reload('host/vulnerabilities', 0).then(function () {
        container[0].scrollIntoView({ behavior: 'smooth' });
    });
});

/**
 *  Event: print all the vulnerabilities of the host, or only those with a fix available
 */
$(document).on('click', '.host-vulnerabilities-filter-btn', function () {
    mycookie.set('tables/host/vulnerabilities/fixable', $(this).attr('fixable'), 1);
    mycookie.set('tables/host/vulnerabilities/offset', 0, 1);
    mytable.reload('host/vulnerabilities', 0);
});

/**
 *  Event: print only the vulnerabilities of the host of a severity, clicking again on the active severity removes the filter
 */
$(document).on('click', '.host-vulnerabilities-level-btn', function () {
    const level = $(this).attr('level');

    if (mycookie.get('tables/host/vulnerabilities/level') == level) {
        mycookie.delete('tables/host/vulnerabilities/level');
    } else {
        mycookie.set('tables/host/vulnerabilities/level', level, 1);
    }

    mycookie.set('tables/host/vulnerabilities/offset', 0, 1);
    mytable.reload('host/vulnerabilities', 0);
});

/**
 *  Event: print only the vulnerabilities of the host in a fix state (e.g. update available), clicking again on the active state
 *  removes the filter
 */
$(document).on('click', '.host-vulnerabilities-state-btn', function () {
    const state = $(this).attr('state');

    if (mycookie.get('tables/host/vulnerabilities/state') == state) {
        mycookie.delete('tables/host/vulnerabilities/state');
    } else {
        mycookie.set('tables/host/vulnerabilities/state', state, 1);
    }

    mycookie.set('tables/host/vulnerabilities/offset', 0, 1);
    mytable.reload('host/vulnerabilities', 0);
});

/**
 *  Event: severity label in the header of the host page (e.g. '40 critical'): print all the vulnerabilities of this severity
 *  in the vulnerabilities of the host (the search and the other filters are removed) and scroll to them
 */
$(document).on('click', '.host-vulnerabilities-link [level]', function (e) {
    const container = $('.reloadable-container[container="host/vulnerabilities"]');

    // The host has not been scanned: the link only goes to the vulnerabilities block
    if ($('.reloadable-table[table="host/vulnerabilities"]').length == 0) {
        return;
    }

    e.preventDefault();

    $('#host-vulnerabilities-search').val('');
    $('#host-vulnerabilities-all-switch').prop('checked', true);
    mycookie.delete('tables/host/vulnerabilities/search');
    mycookie.set('tables/host/vulnerabilities/fixable', 'false', 1);
    mycookie.delete('tables/host/vulnerabilities/state');
    mycookie.set('tables/host/vulnerabilities/level', $(this).attr('level'), 1);
    mycookie.set('tables/host/vulnerabilities/offset', 0, 1);

    mytable.reload('host/vulnerabilities', 0).then(function () {
        container[0].scrollIntoView({ behavior: 'smooth' });
    });
});

/**
 *  Event: debounced search in the vulnerabilities of the host
 */
var hostVulnerabilitiesSearchTimeout = null;
$(document).on('input', '#host-vulnerabilities-search', function () {
    var search = $(this).val();

    clearTimeout(hostVulnerabilitiesSearchTimeout);
    hostVulnerabilitiesSearchTimeout = setTimeout(function () {
        mycookie.set('tables/host/vulnerabilities/search', search, 1);
        mycookie.set('tables/host/vulnerabilities/offset', 0, 1);
        mytable.reload('host/vulnerabilities', 0);
    }, 300);
});

/**
 *  Event: click 'Select all' available packages: select all the packages listed (all the pages of the search and filter), except
 *  those excluded by the profile of the host, or unselect them if they are all selected (see the selection in events/host/actions.js)
 */
$(document).on('click','.available-package-select-all',function () {
    const packages = JSON.parse($(this).attr('packages') || '[]');
    const selection = getAvailablePackagesSelection();
    const selectAll = ($(this).attr('status') != 'selected');

    // Remove the packages listed from the selection, then add them back if they were not all selected
    selection.packages = selection.packages.filter(function (item) {
        return !packages.some(function (listed) {
            return listed.name == item.name;
        });
    });

    if (selectAll) {
        selection.packages = selection.packages.concat(packages);
    }

    setAvailablePackagesSelection(selection, $(this).attr('host-id'));
    restoreAvailablePackagesSelection();
});

/**
 *  Event: show request log details
 *  The log of a request not ended yet is followed while the modal window is open
 */
$(document).on('click','.request-show-log-btn',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    const requestId = $(this).attr('request-id');

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'getRequestLog',
        // Data:
        {
            id: requestId
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        // Print the modal window with the log
        const modalId = mymodal.print(jsonValue.message.content, 'LOG', true);

        if (jsonValue.message.running) {
            followRequestLog(requestId, modalId, jsonValue.message.offset);
        }
    });
});

/**
 *  Add the new lines of the log of a request not ended yet (sent live by the agent of the host) to its modal window,
 *  every 2 seconds until the request ends (its final log then replaces the live one) or the modal window is closed
 *  @param {*} requestId
 *  @param {*} modalId
 *  @param {*} offset position in the log of the content already printed
 */
function followRequestLog(requestId, modalId, offset)
{
    setTimeout(function () {
        if ($('.modal-window-container[modal="' + modalId + '"]').length == 0) {
            return;
        }

        ajaxRequest('host', 'getRequestLog', { id: requestId, offset: offset }, false, false).then(function () {
            const log = jsonValue.message;

            if (!log.running && offset > 0) {
                // Request ended: read its final log from its beginning
                followRequestLog(requestId, modalId, 0);
                return;
            }

            printRequestLog(modalId, log.content, log.reset || offset == 0);

            if (log.running) {
                followRequestLog(requestId, modalId, log.offset);
            }
        }).catch(function () {
            // Log deleted or session expired: stop following it
        });
    }, offset > 0 ? 2000 : 0);
}

/**
 *  Add content to the log printed in a modal window, or replace it, and keep the end of the log visible if it was
 *  @param {*} modalId
 *  @param {*} content
 *  @param {*} replace
 */
function printRequestLog(modalId, content, replace)
{
    const pre = $('.modal-window-container[modal="' + modalId + '"] pre');

    if (pre.length == 0) {
        return;
    }

    // Elements whose end was visible (the <pre> and the content of the modal window can both scroll)
    const followed = pre.add(pre.closest('.modal-window-content')).toArray().filter(function (element) {
        return element.scrollTop + element.clientHeight >= element.scrollHeight - 20;
    });

    if (replace) {
        pre.html(mymodal.formatLines(content));
    } else {
        pre.append(mymodal.formatLines(content));
    }

    followed.forEach(function (element) {
        element.scrollTop = element.scrollHeight;
    });

    mymodal.updateScrollBtns(modalId);
}

/**
 *  Event: show package log details
 */
$(document).on('click','.request-show-package-log-btn',function (e) {
    /**
     *  Retrieve request id, package name and status
     */
    var id = $(this).attr('request-id');
    var package = $(this).attr('package');
    var status = $(this).attr('status');

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'getRequestPackageLog',
        // Data:
        {
            id: id,
            package: package,
            status: status
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        mymodal.print(jsonValue.message, 'LOG', true);
    });
});

/**
 *  Event: show request log details
 */
$(document).on('click','.request-show-more-info-btn',function () {
    const details = $('div.request-details[request-id="' + $(this).attr('request-id') + '"]');

    details.toggle();

    // The chevron of the request follows the details state
    $(this).find('.request-details-chevron').attr('src', '/assets/icons/' + (details.is(':visible') ? 'up' : 'down') + '.svg');
});

/**
 *  Event: cancel a request sent to a host
 */
$(document).on('click','.cancel-request-btn',function (e) {
    // Prevent parent to be triggered (the request details would open)
    e.stopPropagation();

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'cancelRequest',
        // Data:
        {
            id: $(this).attr('request-id')
        },
        // Print success alert:
        true,
        // Print error alert:
        true,
        // Reload container:
        ['hosts/list', 'host/requests']
    );
});

/**
 *  Event: print package history
 */
$(document).on('click','.get-package-timeline',function (e) {
    e.preventDefault();

    const packageName = $(this).attr('packagename')

    mymodal.loading();

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'getPackageTimeline',
        // Data:
        {
            hostid: $(this).attr('hostid'),
            packagename: packageName
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        mymodal.print(jsonValue.message, packageName.toUpperCase(), false)
    }).catch(function () {
        mymodal.closeLoading();
    });
});

/**
 *  Event: print the known vulnerabilities of a package, from the labels of its vulnerabilities (number, what fixes them) in the
 *  packages installed or in the updates available. They are inside the package line or name printing its history: stop the
 *  event there
 */
$(document).on('click', '.get-package-vulnerabilities', function (e) {
    e.preventDefault();
    e.stopPropagation();

    // Line of a package installed (with its version), or name of an update available (without version)
    const item = $(this).closest('[packagename]');
    const packageName = item.attr('packagename');

    mymodal.loading();

    ajaxRequest(
        // Controller:
        'host',
        // Action:
        'get-package-vulnerabilities',
        // Data:
        {
            hostid: item.attr('hostid'),
            packagename: packageName,
            packageversion: item.attr('packageversion') ?? ''
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        mymodal.print(jsonValue.message, packageName.toUpperCase(), false)
    }).catch(function () {
        mymodal.closeLoading();
    });
});

/**
 *  Event: get the event packages details
 */
$(document).on('click', '.event-packages-btn', function (e) {
    const hostId = $(this).attr('host-id');
    const date = $(this).attr('event-date');

    mymodal.loading();

    ajaxRequest(
        // Controller:
        'host/event',
        // Action:
        'get-packages-details',
        // Data:
        {
            hostId: hostId,
            date: date
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(() => {
        // Print the modal with the content
        mymodal.print(jsonValue.message, 'Package events of ' + date, false);
    }).catch(function () {
        mymodal.closeLoading();
    });
});

/**
 *  Event: get the event details
 */
$(document).on('click', '.event-btn', function (e) {
    const hostId = $(this).attr('host-id');
    const id = $(this).attr('event-id');

    mymodal.loading();

    ajaxRequest(
        // Controller:
        'host/event',
        // Action:
        'get-details',
        // Data:
        {
            hostId: hostId,
            id: id
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(() => {
        // Print the modal with the content
        mymodal.print(jsonValue.message, 'Event #' + id, false);
    }).catch(function () {
        mymodal.closeLoading();
    });
});
