/**
 *  Events listeners
 */

/**
 *  Event: show the URL note and example matching the selected source repo type
 */
$(document).on('change', 'input[name=addSourceRepoType]', function () {
    var type = $(this).val();
    var note = $('.source-url-note[source-type="' + type + '"]');

    $('.source-url-note').addClass('hide');
    note.removeClass('hide');
    $('input[name=addSourceUrl]').attr('placeholder', note.attr('placeholder-example'));
});

/**
 *  Event: Add source repo
 */
$(document).on('submit','#add-source-repo-form',function () {
    event.preventDefault();

    var params = {};

    /**
     *  Retrieve source repo type
     */
    params['type'] = $('input[name=addSourceRepoType]:checked').val();

    /**
     *  Retrieve source repo name
     */
    params['name'] = $('input[name=addSourceName]').val();

    /**
     *  Retrieve source repo url
     */
    params['url'] = $('input[name=addSourceUrl]').val();

    ajaxRequest(
        // Controller:
        'repo/source/source',
        // Action:
        'new',
        // Data:
        {
            params: params
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        mypanel.reload('repos/sources/list');
    });

    return false;
});

/**
 *  Print errors in the import panel (errors of an import or of an upload), they stay until the next import or upload
 *  Each block is a list (title) and its errors. The messages are HTML built by the server, with the values of the lists escaped
 *  @param {string} target selector of the container of the errors
 *  @param {array} blocks [{ title: '...', errors: ['...', ...] }, ...]
 */
function sourceListPrintErrors(target, blocks)
{
    const container = $(target).empty();

    blocks.forEach(function (block) {
        const content = $('<div>').append($('<p>').append($('<b>').html(block.title)));

        block.errors.forEach(function (error) {
            content.append($('<p>', { class: 'margin-top-5' }).html('- ' + error));
        });

        container.append($('<div>', { class: 'note-warning' }).append($('<img>', { src: '/assets/icons/warning.svg' })).append(content));
    });
}

/**
 *  Event: import source repositories lists
 *  Each list is imported entirely or not at all: the errors of the lists that could not be imported are printed below the form
 */
$(document).on('submit','#import-source-repos',function (e) {
    e.preventDefault();

    const select = $(this).find('select[name="source-repos-list"]');

    // Errors of the previous import
    $('#import-source-repos-result').empty();

    myalert.print('Importing source repositories...', null, null);

    $.ajax({
        type: 'POST',
        url: '/ajax/controller.php',
        data: {
            controller: 'repo/source/source',
            action: 'import',
            list: select.val(),
            sourceUrl: window.location.href,
            sourceUri: window.location.pathname
        },
        dataType: 'json',
        success: function (data) {
            myalert.print(data.message.message, 'success');
            mypanel.reload('repos/sources/list');
        },
        error: function (jqXHR) {
            const result = jqXHR.responseJSON ? jqXHR.responseJSON.message : null;

            // No answer from the server (e.g. timeout while downloading keys): the import may still be in progress
            if (result === null) {
                myalert.print('No valid answer from the server (HTTP ' + jqXHR.status + '): the import may still be in progress, check the source repositories list in a moment', 'error');
                return;
            }

            // Error not related to a list (e.g. permission)
            if (typeof result === 'string') {
                myalert.print(result, 'error');
                return;
            }

            myalert.print(result.message, 'error');

            const blocks = [];

            result.results.forEach(function (list) {
                if (list.errors.length == 0) {
                    return;
                }

                // The list is named as in the select (description and type)
                const option = select.find('option').filter(function () {
                    return this.value === list.list;
                });

                blocks.push({
                    title: $('<div>').text(option.length ? option.first().text() : list.list).html() + ': nothing was imported',
                    errors: list.errors
                });
            });

            sourceListPrintErrors('#import-source-repos-result', blocks);

            // Source repositories of the other lists have been imported
            if (result.imported > 0) {
                mypanel.reload('repos/sources/list');
            }
        }
    });

    return false;
});

/**
 *  Event: upload a custom source repositories list, checked by the server then added to the lists to import and selected
 *  The errors of an invalid list are printed below the upload button
 */
$(document).on('change', '#source-repos-list-upload-input', function () {
    if (this.files.length == 0) {
        return;
    }

    const file = this.files[0];
    const fileName = $('<div>').text(file.name).html();

    // Allow to upload the same file again (e.g. after fixing it)
    this.value = '';

    // Errors of the previous upload
    $('#source-repos-list-upload-result').empty();

    // Checked by the server too, avoids a useless upload
    if (file.size > 1048576) {
        sourceListPrintErrors('#source-repos-list-upload-result', [{ title: fileName + ' was not added', errors: ['The file must not exceed 1 MB'] }]);
        return;
    }

    const formData = new FormData();
    formData.append('controller', 'repo/source/source');
    formData.append('action', 'upload-list');
    formData.append('list', file);
    formData.append('sourceUrl', window.location.href);
    formData.append('sourceUri', window.location.pathname);

    mylayout.printLoading();

    $.ajax({
        type: 'POST',
        url: '/ajax/controller.php',
        data: formData,
        // Required for file upload: let the browser set the multipart content type and prevent jQuery from serializing the FormData object
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (data) {
            // Lists already selected stay selected, with the uploaded list
            const selected = $('select[name="source-repos-list"]').val() || [];

            myalert.print(data.message.message, 'success');

            mypanel.reload('repos/sources/import').then(function () {
                $('select[name="source-repos-list"]').val(selected.concat([data.message.list])).trigger('change');
            });
        },
        error: function (jqXHR) {
            const response = jqXHR.responseJSON ? jqXHR.responseJSON.message : null;

            // Errors of the list
            if (response && Array.isArray(response.errors)) {
                myalert.print(fileName + ' was not added, see the errors in the panel', 'error');
                sourceListPrintErrors('#source-repos-list-upload-result', [response]);
                return;
            }

            myalert.print(typeof response === 'string' ? response : fileName + ' could not be uploaded (HTTP ' + jqXHR.status + ')', 'error');
        },
        complete: function () {
            mylayout.hideLoading();
        }
    });
});

/**
 *  Event: delete a custom source repositories list
 */
$(document).on('click', '.source-repos-list-delete-btn', function () {
    const path = $(this).attr('path');

    myconfirmbox.print(
        {
            'title': 'Delete list',
            'message': 'The list ' + $('<div>').text(path).html() + ' will be deleted. The source repositories imported from it are kept.',
            'id': 'source-repos-list-delete-confirm-box',
            'buttons': [
                {
                    'text': 'Delete',
                    'color': 'red',
                    'callback': function () {
                        ajaxRequest(
                            // Controller:
                            'repo/source/source',
                            // Action:
                            'delete-list',
                            // Data:
                            {
                                path: path
                            },
                            // Print success alert:
                            true,
                            // Print error alert:
                            true
                        ).then(function () {
                            // Lists selected stay selected (the deleted list has no option anymore)
                            const selected = $('select[name="source-repos-list"]').val() || [];

                            mypanel.reload('repos/sources/import').then(function () {
                                $('select[name="source-repos-list"]').val(selected).trigger('change');
                            });
                        });
                    }
                }
            ]
        }
    );
});

/**
 *  Event: add a distribution, a component, a release version or an arch, alpine, openbsd or freebsd item (repository, architecture, branch, version) when pressing 'Enter' in its input
 *  Triggers the '+' button next to the input, the default action is prevented so that the parent form is not submitted
 *  The keys of the arch, alpine, openbsd and freebsd source repositories are handled by events/repo/source/keys.js
 */
$(document).on('keydown', 'input.source-repo-add-distribution-input, input.source-repo-edit-distribution-add-component-input, input.source-repo-add-releasever-input, input.source-repo-arch-add-input', function (e) {
    if (e.key !== 'Enter' || e.originalEvent.isComposing) {
        return;
    }

    e.preventDefault();
    e.stopPropagation();

    // Ignore key auto-repeat to avoid sending the same value multiple times
    if (e.originalEvent.repeat) {
        return;
    }

    $(this).next('button').trigger('click');
});

/**
 *  Event: Edit source repo
 */
$(document).on('click','.source-repo-form-submit-btn',function () {
    event.preventDefault();

    var id = $(this).attr('source-id');
    var params = {};

    /**
     *  Retrieve the parameters entered by the user and push them into the object
     */
    $('form.source-repo-form[source-id="' + id + '"]').find('.source-param').each(function () {
        var name = $(this).attr('param-name');

        // If input is a checkbox and it is checked then its value is 'true', else its value is 'false'
        if ($(this).attr('type') == 'checkbox') {
            if ($(this).is(":checked")) {
                var value = 'true';
            } else {
                var value = 'false';
            }
        } else {
            var value = $(this).val();
        }

        params[name] = value;
    });

    ajaxRequest(
        // Controller:
        'repo/source/source',
        // Action:
        'edit',
        // Data:
        {
            id: id,
            params: params
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        mypanel.reload('repos/sources/list');
    });

    return false;
});

/**
 *  Event: Show/hide source repo params
 */
$(document).on('click','.source-repo-edit-param-btn',function () {
    var sourceId = $(this).attr('source-id');

    slide('.source-repo-param-div[source-id="' + sourceId + '"]');
});

/**
 *  Set a source repositories list filter (stored in a cookie for PHP to load the right data), go back to the first page and reload the table
 *  @param {string} name
 *  @param {string} value
 */
function setSourceRepoFilter(name, value)
{
    mycookie.set('tables/repos/sources/list/' + name, encodeURIComponent(value), 1);
    mycookie.delete('tables/repos/sources/list/offset');

    mytable.reload('repos/sources/list');
}

/**
 *  Event: open a source repositories type tab
 */
$(document).on('click', '.source-repo-type-btn', function () {
    setSourceRepoFilter('type', $(this).attr('source-type'));
});

/**
 *  Event: search source repositories, the table is reloaded when the user stops typing
 */
var sourceRepoSearchTimeout = null;

$(document).on('input', '#source-repo-search', function () {
    var value = $(this).val().trim();

    clearTimeout(sourceRepoSearchTimeout);

    sourceRepoSearchTimeout = setTimeout(function () {
        setSourceRepoFilter('search', value);
    }, 400);
});

// Escape clears the search, the panel is only closed (see general.js) when the search is already empty
$(document).on('keyup', '#source-repo-search', function (e) {
    if (e.key === 'Escape' && $(this).val() !== '') {
        e.stopPropagation();

        clearTimeout(sourceRepoSearchTimeout);
        $(this).val('');
        setSourceRepoFilter('search', '');
    }
});
