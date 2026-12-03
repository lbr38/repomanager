/**
 *  Icon picker of the groups edit forms (repositories and hosts groups panels)
 *  The icons library is common to repositories and hosts groups. Uploading or deleting an icon updates the pickers
 *  in place, so that the changes not saved yet in the group forms (name, members) are kept
 */

/**
 *  Return a new icon of the picker
 *  @param {string} icon
 */
function groupIconChoice(icon)
{
    return $('<div>', { class: 'group-icon-choice', icon: icon, 'used-by': 0, title: 'Not used' })
        .append($('<img>', { src: '/group-icon/' + icon, alt: '' }))
        .append($('<img>', { src: '/assets/icons/close.svg', class: 'group-icon-delete-btn', title: 'Delete this icon', alt: '' }));
}

/**
 *  Select an icon in a picker
 *  @param {jQuery} picker
 *  @param {string} icon
 */
function groupIconSelect(picker, icon)
{
    picker.find('.group-icon-choice').removeClass('selected');
    picker.find('.group-icon-choice[icon="' + icon + '"]').addClass('selected');
    picker.find('input.group-icon-input').val(icon);
}

/**
 *  Upload an image to the icons library, then add it to all the pickers and select it in the picker it was added from
 *  The image is checked and converted by the server, the checks here only avoid useless uploads
 *  @param {jQuery} picker
 *  @param {File} file
 */
function groupIconUpload(picker, file)
{
    const input = picker.find('input[type="file"]');
    const accepted = input.attr('accept').split(',');

    if (!accepted.includes(file.type)) {
        myalert.print('Unsupported file type, accepted formats are PNG, JPEG, GIF and WEBP', 'error');
        return;
    }

    if (file.size > parseInt(input.attr('max-size'))) {
        myalert.print('The image must not exceed 1 MB', 'error');
        return;
    }

    const formData = new FormData();
    formData.append('controller', 'group');
    formData.append('action', 'upload-icon');
    formData.append('type', picker.attr('group-type'));
    formData.append('icon', file);
    formData.append('sourceUrl', window.location.href);
    formData.append('sourceUri', window.location.pathname);

    // Print a loading icon and prevent other uploads in this picker meanwhile
    mylayout.printLoading();
    picker.addClass('uploading');

    $.ajax({
        type: 'POST',
        url: '/ajax/controller.php',
        data: formData,
        // Required for file upload: let the browser set the multipart content type and prevent jQuery from serializing the FormData object
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (data) {
            const icon = data.message;

            // Add the icon to all the pickers, unless it is already in the library (same image uploaded again)
            $('.group-icon-picker').each(function () {
                if ($(this).find('.group-icon-choice[icon="' + icon + '"]').length == 0) {
                    $(this).find('.group-icon-upload-btn').before(groupIconChoice(icon));
                }
            });

            groupIconSelect(picker, icon);

            myalert.print('Icon added, save the group to apply it', 'success');
        },
        error: function (jqXHR) {
            myalert.print(jqXHR.responseJSON ? jqXHR.responseJSON.message : 'The image could not be uploaded', 'error');
        },
        complete: function () {
            mylayout.hideLoading();
            picker.removeClass('uploading');
        }
    });
}

/**
 *  Event: select an icon
 */
$(document).on('click', '.group-icon-choice', function () {
    groupIconSelect($(this).closest('.group-icon-picker'), $(this).attr('icon'));
});

/**
 *  Event: image selected with the '+' button
 */
$(document).on('change', '.group-icon-picker input[type="file"]', function () {
    if (this.files.length > 0) {
        groupIconUpload($(this).closest('.group-icon-picker'), this.files[0]);
    }

    // Allow to select the same file again
    this.value = '';
});

/**
 *  Events: image dropped on the picker
 */
$(document).on('dragenter dragover', '.group-icon-picker', function (e) {
    e.preventDefault();
    $(this).addClass('dragover');
});

$(document).on('dragleave', '.group-icon-picker', function (e) {
    // Ignore the events of the children of the picker
    if (!this.contains(e.originalEvent.relatedTarget)) {
        $(this).removeClass('dragover');
    }
});

$(document).on('drop', '.group-icon-picker', function (e) {
    e.preventDefault();
    $(this).removeClass('dragover');

    const files = e.originalEvent.dataTransfer.files;

    if (files.length > 0) {
        groupIconUpload($(this), files[0]);
    }
});

/**
 *  Event: delete an icon from the library
 */
$(document).on('click', '.group-icon-delete-btn', function (e) {
    // Do not select the icon
    e.stopPropagation();

    const choice = $(this).closest('.group-icon-choice');
    const icon = choice.attr('icon');
    const usedBy = parseInt(choice.attr('used-by'));
    let message = 'This icon is not used by any group.';

    if (usedBy > 0) {
        message = 'This icon is used by ' + usedBy + ' group' + (usedBy > 1 ? 's' : '') + ', ' + (usedBy > 1 ? 'they' : 'it') + ' will get the default icon back.';
    }

    myconfirmbox.print(
        {
            'title': 'Delete icon',
            'message': message,
            'id': 'group-icon-delete-confirm-box',
            'buttons': [
                {
                    'text': 'Delete',
                    'color': 'red',
                    'callback': function () {
                        ajaxRequest(
                            // Controller:
                            'group',
                            // Action:
                            'delete-icon',
                            // Data:
                            {
                                icon: icon,
                                type: choice.closest('.group-icon-picker').attr('group-type')
                            },
                            // Print success alert:
                            true,
                            // Print error alert:
                            true
                        ).then(function () {
                            // Pickers where the icon was selected go back to the default icon
                            $('.group-icon-choice.selected[icon="' + icon + '"]').each(function () {
                                groupIconSelect($(this).closest('.group-icon-picker'), '');
                            });

                            $('.group-icon-choice[icon="' + icon + '"]').remove();

                            // Groups of the panel using the icon now have the default icon
                            $('img.group-panel-icon[src="/group-icon/' + icon + '"]').attr('src', '/assets/icons/folder.svg').removeClass('group-custom-icon').addClass('lowopacity-cst');
                        });
                    }
                }
            ]
        }
    );
});
