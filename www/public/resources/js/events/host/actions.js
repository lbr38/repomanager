/**
 *  Event: install packages on one host
 */
$(document).on('click','.host-install-packages-btn',function () {
    var id = $(this).attr('host-id');

    mypanel.get('hosts/requests/install-packages', {hostId: id});
});

/**
 *  Event: install packages on multiple selected hosts
 */
$(document).on('click','.hosts-install-packages-btn',function () {
    var hosts = [];

    // Get all checked checkbox
    $('input[type="checkbox"][name="checkbox-host[]"]').each(function () {
        // If checkbox is checked then add host id to hosts array
        if (this.checked) {
            hosts.push($(this).val());
        }
    });

    mypanel.get('hosts/requests/install-packages', {hostsId: hosts});
});

/**
 *  Event: click on 'Install' button to install packages
 */
$(document).on('submit', '#host-install-packages-form', function () {
    event.preventDefault();

    var obj = {};

    /**
     *  Retrieve all parameters from the form
     */
    $(this).find('.request-param').each(function () {
        /**
         *  Retrieve the parameter name (input name) and its value (input value)
         */
        var name = $(this).attr('param-name');

        /**
         *  If the input is a checkbox and it is checked then its value will be 'true'
         *  If it is not checked then its value will be 'false'
         */
        if ($(this).attr('type') == 'checkbox') {
            if ($(this).is(":checked")) {
                var value = 'true';
            } else {
                var value = 'false';
            }

        /**
         *  If the input is a radio button then we only retrieve its value if it is checked, otherwise we move on to the next parameter
         */
        } else if ($(this).attr('type') == 'radio') {
            if ($(this).is(":checked")) {
                var value = $(this).val();
            } else {
                return; // return is the equivalent of 'continue' for jquery loops .each()
            }
        } else {
            /**
             *  If the input is not a checkbox then we retrieve its value
             */
            var value = $(this).val();
        }

        obj[name] = value;
    });

    ajaxRequest(
        // Controller:
        'host/execute',
        // Action:
        'install-packages',
        // Data:
        {
            params: obj
        },
        // Print success alert:
        true,
        // Print error alert:
        true,
        // Reload container:
        []
    );

    return false;
});

/**
 *  Event: update packages on one host
 */
$(document).on('click','.host-update-packages-btn',function () {
    var id = $(this).attr('host-id');

    mypanel.get('hosts/requests/update-packages', {hostId: id});
});

/**
 *  Event: click on a host-line to select it
 *  Do not trigger if the user clicked on a link (<a>)
 */
$(document).on('click', '.host-line', function (e) {
    // Ignore clicks on links, the checkbox itself, or the description and tags area and buttons (see events/host/edit.js)
    if ($(e.target).closest('a, input[name="checkbox-host[]"], .host-add-description-btn, .host-add-tags-btn, .host-line-meta').length) {
        return;
    }

    // Find the checkbox inside this container and toggle it
    var checkbox = $(this).find('input[name="checkbox-host[]"]');

    if (checkbox.length) {
        checkbox.click();
    }
});

/**
 *  Event: toggle selected state on host-line when checkbox is checked/unchecked
 */
$(document).on('change', 'input[name="checkbox-host[]"]', function () {
    var container = $(this).closest('.host-line');

    if ($(this).is(':checked')) {
        container.addClass('host-selected');
    } else {
        container.removeClass('host-selected');
    }

    const group = $(this).attr('group');
    const button = $('.select-group-hosts-btn[group="' + group + '"]');
    const groupCheckboxes = $('input[name="checkbox-host[]"][group="' + group + '"]').filter(function () {
        return $(this).closest('.host-line').is(':visible');
    });
    const checkedCount = groupCheckboxes.filter(':checked').length;
    const isAllSelected = groupCheckboxes.length > 0 && checkedCount === groupCheckboxes.length;

    button.toggleClass('hide', checkedCount === 0);
    button.attr('status', isAllSelected ? 'selected' : '');
    button.find('.select-group-hosts-checkbox').prop('checked', isAllSelected);
});

/**
 *  Event: when a host checkbox is checked
 */
$(document).on('click','input[type="checkbox"][name="checkbox-host[]"]',function () {
    // Print actions for selected hosts
    myhost.getActionBox();
});

/**
 *  Event: when a 'Select all' button is clicked, it selects all checkbox-host[] of the group
 */
$(document).on('click', '.select-group-hosts-btn', function () {
    // Retrieve the group name of the button which has been clicked
    const group = $(this).attr('group');
    const checkbox = $(this).find('.select-group-hosts-checkbox');

    // Retrieve checkbox status
    const status = $(this).attr('status');

    // Retrieve all checkboxes of the group (filter by visible host-line parent since checkboxes are hidden)
    const hostsCheckboxes = $('input[name="checkbox-host[]"][group="' + group + '"]').filter(function () {
        return $(this).closest('.host-line').is(':visible');
    });

    // If current status is 'selected', then unselect all hosts
    if (status == 'selected') {
        hostsCheckboxes.each(function () {
            if ($(this).is(':checked')) {
                $(this).prop('checked', false).trigger('change');
            }
        });

        // Clear selected status
        $(this).attr('status', '');
        checkbox.prop('checked', false);

    // Make sure the 'Select all hosts' button is unchecked
    } else {
        // Check all checkbox-host[] of the same group
        hostsCheckboxes.each(function () {
            if (!$(this).is(':checked')) {
                $(this).prop('checked', true).trigger('change');
            }
        });

        // Set status to 'selected'
        $(this).attr('status', 'selected');
        checkbox.prop('checked', true);
    }

    // Print actions for selected hosts
    myhost.getActionBox();
});

/**
 *  Event: click on 'Select all hosts' checkbox
 */
$(document).on('click', '#select-all-hosts', function () {
    /**
     *  Retrieve all host groups checkboxes that are visible
     */
    const hostGroupsButtons = $('.select-group-hosts-btn');

    /**
     *  Retrieve all hosts checkboxes (filter by visible host-line parent)
     */
    const hostCheckboxes = $('input[type="checkbox"][name="checkbox-host[]"]').filter(function () {
        return $(this).closest('.host-line').is(':visible');
    });

    /**
     *  Retrieve select status
     */
    const selectStatus = $(this).attr('status');

    /**
     *  If current status is not 'selected', then select all hosts
     */
    if (selectStatus != 'selected') {
        hostGroupsButtons.each(function () {
            const checkbox = $(this).find('.select-group-hosts-checkbox');

            if (!checkbox.is(':checked')) {
                checkbox.prop('checked', true);
                $(this).attr('status', 'selected');
            }
        });

        hostCheckboxes.each(function () {
            if (!$(this).is(':checked')) {
                $(this).prop('checked', true).trigger('change');
            }
        });

        // Set status to 'selected'
        $(this).attr('status', 'selected');

        // Make sure the 'Select all hosts' button is visible and is checked
        $(this).css('opacity', '1');
        $(this).css('filter', 'initial');
        $(this).find('input[type="checkbox"]').prop('checked', true);

    /**
     *  Otherwise, unselect all hosts
     */
    } else {
        hostGroupsButtons.each(function () {
            const checkbox = $(this).find('.select-group-hosts-checkbox');

            if (checkbox.is(':checked')) {
                checkbox.prop('checked', false);
                $(this).attr('status', '');
            }
        });

        hostCheckboxes.each(function () {
            if ($(this).is(':checked')) {
                $(this).prop('checked', false).trigger('change');
            }
        });

        // Clear selected status
        $(this).attr('status', '');

        // Make sure the 'Select all hosts' button is unchecked
        $(this).css('opacity', '');
        $(this).css('filter', '');
        $(this).find('input[type="checkbox"]').prop('checked', false);
    }

    // Print actions for selected hosts
    myhost.getActionBox();
});

/**
 *  Event: select package update type
 */
$(document).on('change','input[type="radio"][param-name="update-type"]',function () {
    // Show / hide the div containing the list of packages to update
    if ($('input[type="radio"]#update-all-pkg').is(':checked')) {
        $('div#update-specific-pkg-div').hide();
    } else {
        $('div#update-specific-pkg-div').show();
    }
});

/**
 *  Event: click on 'Update' button to update packages
 */
$(document).on('submit', '#host-update-packages-form', function () {
    event.preventDefault();

    var obj = {};

    /**
     *  Retrieve all parameters from the form
     */
    $(this).find('.request-param').each(function () {
        /**
         *  Retrieve the parameter name (input name) and its value (input value)
         */
        var name = $(this).attr('param-name');

        /**
         *  If the input is a checkbox and it is checked then its value will be 'true'
         *  If it is not checked then its value will be 'false'
         */
        if ($(this).attr('type') == 'checkbox') {
            if ($(this).is(":checked")) {
                var value = 'true';
            } else {
                var value = 'false';
            }

        /**
         *  If the input is a radio button then we only retrieve its value if it is checked, otherwise we move on to the next parameter
         */
        } else if ($(this).attr('type') == 'radio') {
            if ($(this).is(":checked")) {
                var value = $(this).val();
            } else {
                return; // return is the equivalent of 'continue' for jquery loops .each()
            }
        } else {
            /**
             *  If the input is not a checkbox then we retrieve its value
             */
            var value = $(this).val();
        }

        obj[name] = value;
    });

    ajaxRequest(
        // Controller:
        'host/execute',
        // Action:
        'update-packages',
        // Data:
        {
            params: obj
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        // The update is requested: clear the selection of the available packages to update, if any
        sessionStorage.removeItem(availablePackagesSelectionKey);
        restoreAvailablePackagesSelection();
    });

    return false;
});

/**
 *  Event: click on a host-package-item to select it
 */
$(document).on('click', '.host-package-item', function (e) {
    // Ignore if clicked on a link, the checkbox itself, or the package timeline trigger
    if ($(e.target).closest('a, .get-package-timeline').length || $(e.target).is('.available-package-checkbox')) {
        return;
    }

    var checkbox = $(this).find('.available-package-checkbox');
    if (checkbox.length) {
        checkbox.trigger('click');
    }
});

/**
 *  Event: toggle selected state on host-package-item when checkbox changes
 */
$(document).on('change', '.available-package-checkbox', function () {
    var container = $(this).closest('.host-package-item');
    if (this.checked) {
        container.addClass('host-package-selected');
    } else {
        container.removeClass('host-package-selected');
    }
});

/**
 *  Selection of the available packages to update ({packages: [{name, available_version}]}, one version per package), kept in the
 *  session storage of the tab while the list is reloaded (page, search, filter): a cookie is limited to 4 KB, about 50 packages
 *  It is cleared on each full page load, like the cookies of the tables
 */
const availablePackagesSelectionKey = 'host/available-packages/selected';
sessionStorage.removeItem(availablePackagesSelectionKey);

/**
 *  Return the selection of the available packages to update
 */
function getAvailablePackagesSelection()
{
    try {
        const selection = JSON.parse(sessionStorage.getItem(availablePackagesSelectionKey));

        if (selection && Array.isArray(selection.packages)) {
            return selection;
        }
    } catch (e) {
        // An invalid selection is reset
    }

    return { packages: [] };
}

/**
 *  Save the selection of the available packages to update, then print the confirm box to request their update, or close it if
 *  no package is selected
 */
function setAvailablePackagesSelection(selection, hostId)
{
    sessionStorage.setItem(availablePackagesSelectionKey, JSON.stringify(selection));

    const count = selection.packages.length;

    if (count == 0) {
        myconfirmbox.close();
        return;
    }

    myconfirmbox.print(
        {
            'title': 'Update packages',
            'message': count + ' package' + (count > 1 ? 's' : '') + ' selected.',
            'id': 'update-available-packages-confirm-box',
            'buttons': [
            {
                'text': 'Request',
                'color': 'red',
                'callback': function () {
                    // Open the update panel to set the update options, prefilled with the host and the packages selected
                    mypanel.get('hosts/requests/update-packages', {
                        hostsId: [hostId],
                        packages: getAvailablePackagesSelection().packages.map(function (item) {
                            return item.name;
                        })
                    });
                }
            }]
        }
    );
}

/**
 *  Check the available packages printed that are selected, and the 'Select all' button if all the packages it selects are
 *  (called each time the list of available packages is printed, and when the selection changes)
 */
function restoreAvailablePackagesSelection()
{
    const selected = getAvailablePackagesSelection().packages;
    const isSelected = function (name, version) {
        return selected.some(function (item) {
            return item.name == name && item.available_version == version;
        });
    };

    $('.available-package-checkbox').each(function () {
        const checked = isSelected($(this).attr('package'), $(this).attr('version'));

        $(this).prop('checked', checked);
        $(this).closest('.host-package-item').toggleClass('host-package-selected', checked);
    });

    $('.available-package-select-all').each(function () {
        const packages = JSON.parse($(this).attr('packages') || '[]');
        const allSelected = packages.length > 0 && packages.every(function (item) {
            return isSelected(item.name, item.available_version);
        });

        $(this).attr('status', allSelected ? 'selected' : '');
        $(this).find('input[type="checkbox"]').prop('checked', allSelected);
    });
}

/**
 *  Event: available package checkbox selection
 */
$(document).on('click','input[type="checkbox"].available-package-checkbox',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    const selection = getAvailablePackagesSelection();
    const name = $(this).attr('package');

    // Remove the package from the selection, then add it back with the version printed if the checkbox is checked
    selection.packages = selection.packages.filter(function (item) {
        return item.name != name;
    });

    if (this.checked) {
        selection.packages.push({
            name: name,
            available_version: $(this).attr('version')
        });
    }

    setAvailablePackagesSelection(selection, $(this).attr('host-id'));

    // Update the visual state of the packages and of the 'Select all' button
    restoreAvailablePackagesSelection();
});

/**
 *  Event: when host reset button is clicked
 */
$(document).on('click','#host-reset-btn',function () {
    var id = $(this).attr('host-id');

    myconfirmbox.print(
        {
            'title': 'Reset host',
            'message': 'Do you really want to reset the host informations?',
            'buttons': [
            {
                'text': 'Reset',
                'color': 'red',
                'callback': function () {
                    executeAction('reset', [id]);
                }
            }]
        }
    );
});

/**
 *  Event: when host delete button is clicked
 */
$(document).on('click','#host-delete-btn',function () {
    var id = $(this).attr('host-id');

    myconfirmbox.print(
        {
            'title': 'Delete host',
            'message': 'Do you really want to delete the host?',
            'buttons': [
            {
                'text': 'Delete',
                'color': 'red',
                'callback': function () {
                    ajaxRequest(
                        // Controller:
                        'host/execute',
                        // Action:
                        'action',
                        // Data:
                        {
                            exec: 'delete',
                            hosts: [id]
                        },
                        // Print success alert:
                        true,
                        // Print error alert:
                        true
                    ).then(function () {
                        // The host no longer exists, redirect to the hosts list
                        setTimeout(function () {
                            window.location.href = '/hosts';
                        }, 1500);
                    });
                }
            }]
        }
    );
});

/**
 *  Event: when a single host action button is clicked
 */
$(document).on('click','#host-request-btn',function () {
    var id = $(this).attr('host-id');

    // The buttons that will be displayed in the confirm box
    var buttons = [];

    /**
     *  The list of allowed actions the user can execute on the selected hosts
     *  By default: all, unless the user has specific permissions
     *  Those permissions are later verified by the server so even if the user tries to execute an action he is not allowed to, it will not work
     */
    var allowedActions = ['request-general-infos', 'request-packages-infos', 'update-packages'];

    // Get permissions from cookie
    if (mycookie.exists('user_permissions')) {
        var userPermissions = JSON.parse(mycookie.get('user_permissions'));

        // Reset allowed actions array
        var allowedActions = [];

        // Loop through all permissions and check if the user has the permission to execute the action
        if (userPermissions.hosts && userPermissions.hosts['allowed-actions']) {
            var allowedActions = userPermissions.hosts['allowed-actions'];
        }
    }

    // Define confirm box buttons depending on the allowed actions
    if (allowedActions.includes('request-general-infos')) {
        buttons.push(
            {
                'text': 'Request general information',
                'callback': function () {
                    executeAction('request-general-infos', [id]);
                }
            }
        );
    }

    if (allowedActions.includes('request-packages-infos')) {
        buttons.push(
            {
                'text': 'Request package information',
                'callback': function () {
                    executeAction('request-packages-infos', [id]);
                }
            }
        );
    }

    if (allowedActions.includes('update-packages')) {
        buttons.push(
            {
                'text': 'Update packages',
                'callback': function () {
                    mypanel.get('hosts/requests/update-packages', {
                        hostsId: [id]
                    });
                }
            }
        );
    }

    myconfirmbox.print(
        {
            'title': 'Request',
            'message': 'Select a request to send to the host',
            'id': 'host-request-confirm-box',
            'buttons': buttons
        }
    );
});
