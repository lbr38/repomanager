/**
 *  The list of containers that must use Morphdom to update their content
 *  @type {Array}
 */
const containersUsingMorphdom = [
    // 'repos/properties',
    'tasks/log',
    'snapshot/list',
    'host/requests',
];

/**
 *  Containers supporting a partial reload.
 *  When the user is actively interacting with such a container (focused element, checked
 *  checkbox, non-empty text input), the whole container is not replaced. Instead, only the
 *  items that are not busy themselves are refreshed, so the user selections and inputs are kept
 *  while the rest of the container stays up to date.
 *
 *  item: selector of the repeated item inside the container
 *  key:  attribute uniquely identifying an item, used to match current and new items
 *  @type {Object}
 */
const containersPartialReload = {
    'repos/list': { item: '.repo-item-wrapper', key: 'repo-id' },
};

/**
 *  Containers whose reload must wait: while the function returns true, the reload is postponed (see Container.reload())
 *  Avoids replacing content that the user is currently moving
 *  @type {Object}
 */
const containersReloadHold = {
    // A repository is being moved by drag and drop, or its new position is being saved
    'repos/list': function () {
        return typeof myrepo !== 'undefined' && myrepo.sorting;
    },
};

/**
 *  Per-container Morphdom rules: element is a CSS selector; key identifies an item
 *  by its attributes. skipIf prevents updates; preserveAttributes and preserveClasses
 *  retain only the configured state while allowing content updates.
 *  @type {Object}
 */
const morphdomSkipRules = {
    'tasks/log': [
        // The lines of a step are updated by TaskLog, the server always renders the first or latest ones
        { element: '.task-step-content', key: ['task-id', 'step'], skipIf: 'always' },
        { element: '.task-step', key: ['task-id', 'step'], preserveClasses: ['step-open'] },
    ],
    'snapshot/list': [
        // Filled client-side: the server always renders them in their initial state
        { element: '#loading-tree, #browse-search-input, #browse-search-results, #explorer', skipIf: 'always' },
    ],
    'host/requests': [
        // The details unfolded by the user stay unfolded while the requests are refreshed (e.g. progress of a running update)
        { element: '.host-request-item', key: ['request-id'] },
        { element: '.request-details', key: ['request-id'], preserveAttributes: ['style'] },
        { element: '.request-details-chevron', key: ['request-id'], preserveAttributes: ['src'] },
    ],
};

/**
 *  Functions executed after a container has been reloaded
 *  @type {Object}
 */
const postReloadFunctions = {
    // Add or remove the running tasks dot on the favicon
    'header/menu': function () {
        mylayout.updateFavicon();
    },

    // Re-apply the current search on the hosts that have just been refreshed (restored from the URL if the input has been reset)
    'hosts/list': function () {
        HostSearch.restore();
    },

    // Re-apply the current search on the repositories that have just been refreshed (restored from the URL if the input has been reset)
    'repos/list': function () {
        RepoSearch.restore();
        // Collapse again the groups that were collapsed before the reload
        myrepo.restoreGroups();
        // Make the new groups sortable by drag and drop
        myrepo.initSort();
    },

    // Follow the task if it has just started, or print its last lines if it has just ended
    'tasks/log': function () {
        mytasklog.init();
    },

    // Restore the expanded look of sub-tasks toggle buttons whose sub-tasks were left unfolded before the reload
    'tasks/tasks': function () {
        $('.toggle-subtasks-btn').each(function () {
            var subTasksSelector = '.task-item-children[task-id="' + $(this).attr('task-id') + '"]';

            if (sessionStorage.getItem(subTasksSelector + '/opened') == 'true') {
                $(this).addClass('subtasks-expanded').attr('title', 'Collapse sub-tasks');
            }
        });
    },

    // Refresh the package tree only when the user is not exploring it (search, selection, expanded directory)
    'snapshot/list': function () {
        const explorer = $('#explorer');
        const exploring = $('#browse-search-input').val().trim() !== ''
            || explorer.find('input[type="checkbox"]:checked').length > 0
            || explorer.find('.explorer-toggle').filter(function () {
                return $(this).data('loaded') && $(this).next('ul').css('display') !== 'none';
            }).length > 0;

        if (!exploring) {
            mysnapshot.reloadTree();
        }
    },
};

/**
 *  Default morphdom skip rules, apply to all containers
 *  @type {Array}
 */
const defaultMorphdomSkipRules = [
    { element: 'INPUT[type="checkbox"]', skipIf: 'checked' },
    { element: 'CANVAS', skipIf: 'always' }
];
