/**
 *  Log of a task (/task/<id>)
 *
 *  The page follows a running task: its running step is unfolded and its latest lines are printed as they are logged, until the user
 *  pauses the follow (button) or scrolls up in the log. Only one request is sent per refresh, and none while the follow is paused or
 *  the tab is hidden.
 *
 *  A step can have tens of thousands of lines, so only a few of them are in the page. The others are loaded when the user scrolls,
 *  searches or filters them (see \Controllers\Task\Step).
 */
class TaskLog
{
    constructor()
    {
        // Delay (ms) between two refreshes of a running task, of a task that has no step (see isWaiting()), and after a failure
        this.followDelay = 1000;
        this.waitDelay = 2000;
        this.retryDelay = 3000;

        // Maximum number of lines of a step kept in the page
        this.maxLines = 300;

        // Distance (px) from the edge of the log of a step below which the next lines are loaded
        this.loadDistance = 1000;

        // Distance (px) below which a scroll is not considered as intended by the user
        this.scrollTolerance = 20;

        // Duration (ms) of the scroll animations, and those in progress
        this.animationDuration = 300;
        this.animations = new Map();

        this.taskId = null;
        this.refreshing = false;
    }

    /**
     * Take into account the log that has just been printed by the server (page loaded, or container reloaded)
     */
    init()
    {
        // The logs of the old format are not refreshed
        const container = $('#task-refresh-container:not([legacy])');
        const taskId = container.attr('task-id') ?? null;
        const status = container.attr('task-status');

        if (this.taskId !== taskId) {
            // First display of this task
            this.taskId = taskId;
            this.following = mycookie.get('autoscroll') != 'false';
            this.pausedStep = null;
            this.failures = 0;

            // The page goes down to the latest lines, until the user scrolls up
            this.sticky = true;
            this.pageTop = window.scrollY;

            // Steps unfolded by the follow: they are folded once completed
            this.unfolded = new Set();

            // Start time of the durations updated every second
            this.clocks = new Map();

            this.ending = false;
        } else if (this.status == 'running' && status != 'running') {
            // The task has just ended, its last lines remain to be printed
            this.ending = true;
        }

        this.status = status;
        this.initSteps();
        this.updateButton();
        this.updateClocks();
        this.scrollPage();
        this.schedule(this.ending ? 0 : null);
    }

    /**
     * Initialize the steps that have just been added to the page
     * The running step and the steps that failed are printed unfolded on their latest lines
     */
    initSteps()
    {
        $('.task-step-content').each((index, element) => {
            const box = $(element);

            if (box.data('criteria') !== undefined) {
                return;
            }

            // Search and filter of the lines that are printed
            box.data('criteria', JSON.stringify(this.getCriteria(box)));

            this.scrollToBottom(box);

            if (box.attr('status') == 'running' && !box.hasClass('hide')) {
                this.unfolded.add(box.attr('step'));
            }
        });
    }

    /**
     * Plan the next refresh, if the log has to be refreshed
     */
    schedule(delay = null)
    {
        clearTimeout(this.timer);

        if (this.isLive()) {
            this.timer = setTimeout(() => this.refresh(), delay ?? (this.isWaiting() ? this.waitDelay : this.followDelay));
        }
    }

    /**
     * Plan the reload of the whole container instead of the next refresh, init() is then executed
     */
    reload(delay)
    {
        clearTimeout(this.timer);

        this.timer = setTimeout(() => {
            mycontainer.reload('tasks/log').catch(() => this.schedule(this.retryDelay));
        }, delay);
    }

    /**
     * Return true if the log has to be refreshed
     */
    isLive()
    {
        if (!this.taskId || document.hidden) {
            return false;
        }

        return this.ending || this.isWaiting() || (this.status == 'running' && this.following);
    }

    /**
     * Return true if the task has no step to follow: it is queued, it has just started, or it only dispatches sub-tasks
     */
    isWaiting()
    {
        return this.status == 'queued' || (this.status == 'running' && !$('.steps-container').length);
    }

    /**
     * Return true if the latest lines of a step are printed as they are logged
     */
    isFollowed(box)
    {
        return this.following && (this.status == 'running' || this.ending) && box.attr('status') == 'running' && !box.hasClass('hide');
    }

    /**
     * Return true if the user has selected some text in a step
     */
    isSelected(box)
    {
        const selection = window.getSelection();

        // Ignore the spaces selected by mistake (e.g. click on a button while moving the mouse)
        return !selection.isCollapsed && selection.toString().trim() !== '' && (box[0].contains(selection.anchorNode) || box[0].contains(selection.focusNode));
    }

    /**
     * Return the header of a step
     */
    getHeader(step)
    {
        return $('.task-step[step="' + step + '"]');
    }

    /**
     * Return the box containing the lines of a step
     */
    getBox(step)
    {
        return $('.task-step-content[step="' + step + '"]');
    }

    /**
     * Return the Ids of the lines of a step printed as running
     */
    getRunning(box)
    {
        return box.find('.task-sub-step-content[status="running"]').get().map(line => line.getAttribute('key'));
    }

    /**
     * Return the current search and filter of a step
     */
    getCriteria(box)
    {
        return {
            search: (box.find('.task-step-search').val() ?? '').trim(),
            filter: box.attr('filter') ?? ''
        };
    }

    /**
     * Return true if the user is searching or filtering the lines of a step
     */
    isSearched(box)
    {
        const criteria = this.getCriteria(box);

        return criteria.search !== '' || criteria.filter !== '';
    }

    /**
     * Return true if the follow has been paused by a scroll in this step: it is resumed once the user is back to its end
     * (not to the last line found by a search)
     */
    isResumable(box)
    {
        return !this.following && this.pausedStep === box.attr('step') && this.status == 'running' && box.attr('status') == 'running' && !this.isSearched(box);
    }

    /**
     * Send a request about the task to the server and return its response
     */
    request(action, data)
    {
        return ajaxRequest(
            // Controller:
            'task',
            // Action:
            action,
            // Data:
            $.extend({ taskId: this.taskId }, data),
            // Print success alert:
            false,
            // Print error alert:
            'console'
        ).then(() => jsonValue.message);
    }

    /**
     * Refresh the log: new steps, status of the steps and latest lines of the followed one
     */
    refresh()
    {
        if (this.refreshing || !this.isLive()) {
            return;
        }

        const taskId = this.taskId;
        const ending = this.ending;
        const steps = this.getDisplayedSteps();
        const start = performance.now();

        this.refreshing = true;

        this.request('get-log', { steps: JSON.stringify(steps), follow: this.following }).then(log => {
            // Let the server breathe if it needs time to answer (e.g. search in tens of thousands of lines)
            const delay = Math.max(this.isWaiting() ? this.waitDelay : this.followDelay, (performance.now() - start) * 10);

            this.failures = 0;

            // Another task has been displayed in the meantime
            if (taskId !== this.taskId) {
                this.schedule();
                return;
            }

            const complete = this.update(log, steps);

            // The task has ended and its last lines are printed
            if (ending && complete) {
                this.ending = false;
            }

            /**
             *  Reload the whole container when the task has started or ended, when a sub-task has started or ended, or to print the first step
             *  The end of a task is set just before its last messages and its duration are saved, so wait for them
             */
            if (log.status !== this.status || log['sub-tasks-status'] !== $('#task-refresh-container').attr('sub-tasks-status') || (log.steps.length && !$('.steps-container').length)) {
                this.reload(this.status == 'running' && log.status != 'running' ? 1000 : 0);
                return;
            }

            this.schedule(delay);
        }).catch(error => {
            console.error('Failed to refresh the log: ' + error);

            this.failures++;

            // Warn the user once, unless the interruption is only momentary
            if (this.failures == 2) {
                myalert.print('The log could not be refreshed, trying again...', 'error');
            }

            this.schedule(this.retryDelay);
        }).finally(() => {
            this.refreshing = false;
        });
    }

    /**
     * Return the state of the displayed steps, so that the server only returns what has changed
     */
    getDisplayedSteps()
    {
        const steps = {};

        $('.task-step').each((index, element) => {
            const step = $(element).attr('step');
            const box = this.getBox(step);

            // The box of a step remains 'running' until its last lines are printed
            if (box.attr('status') != 'running') {
                steps[step] = { status: $(element).attr('status'), lines: box.length > 0 };
                return;
            }

            steps[step] = {
                status: 'running',
                lines: true,
                follow: this.isFollowed(box) && !this.isSelected(box),
                running: this.getRunning(box),
                ...this.getCriteria(box)
            };
        });

        return steps;
    }

    /**
     * Update the page with the response of the server
     * Return false if some lines remain to be printed by the next refresh
     */
    update(log, displayed)
    {
        let complete = true;

        for (const step of log.steps) {
            complete = this.updateStep(step, displayed[step.id] ?? {}) && complete;
        }

        if (log.elapsed !== null) {
            $('.task-live-duration[timer="task"]').attr('elapsed', log.elapsed);
        }

        this.updateClocks();
        this.scrollPage();

        return complete;
    }

    /**
     * Update a step with the response of the server
     * Return false if its lines remain to be printed by the next refresh
     */
    updateStep(step, displayed)
    {
        const header = this.getHeader(step.id);
        const box = this.getBox(step.id);

        if (header.length) {
            const updated = $(step.header);

            // Keep the step folded or unfolded
            if (box.length) {
                updated.toggleClass('step-open', !box.hasClass('hide'));
            }

            morphdom(header[0], updated[0]);
        } else {
            $('.steps-container').append(step.header);
        }

        // First lines of the step
        if (!box.length) {
            this.getHeader(step.id).after(step.content);
            this.initSteps();
            return true;
        }

        const criteria = this.getCriteria(box);
        const followed = this.isFollowed(box);

        /**
         *  Leave the lines untouched if the user is selecting some text in them, or if the user has modified the search or unfolded the
         *  step since the request has been sent
         */
        if (this.isSelected(box) || criteria.search !== displayed.search || criteria.filter !== displayed.filter || (followed && !displayed.follow)) {
            return false;
        }

        this.updateToolbar(box, step.toolbar);
        this.updateRunning(box, step.updated);
        box.attr('status', step.status);

        if (followed) {
            this.updateLines(box, step, criteria);
        } else if (!this.isResumable(box)) {
            // Lines may have been logged since, they are loaded if the user scrolls down
            box.find('.task-sub-step-container').attr('more-after', 'true');
        }

        // A completed step that was unfolded by the follow is folded, unless it has failed or the user is searching in it
        if (step.status != 'running' && this.unfolded.delete(String(step.id)) && !['error', 'stopped'].includes(step.status) && !this.isSearched(box)) {
            this.toggle(step.id, false);
        }

        return true;
    }

    /**
     * Return the lines contained in the HTML returned by the server
     */
    parseLines(html)
    {
        return $($.parseHTML(html ?? '')).filter('.task-sub-step-content').get();
    }

    /**
     * Update the lines of a step that were printed as running
     */
    updateRunning(box, html)
    {
        for (const line of this.parseLines(html)) {
            this.updateLine(box.find('.task-sub-step-content[key="' + line.getAttribute('key') + '"]')[0], line);
        }
    }

    /**
     * Print the latest lines of a step below those already printed
     */
    updateLines(box, log, criteria)
    {
        const container = box.find('.task-sub-step-container');
        const printed = container.children('.task-sub-step-content').get();
        const lines = this.parseLines(log.lines);
        const key = line => Number(line.getAttribute('key'));

        // Nothing in common with the lines already printed
        if (!lines.length || !printed.length || key(lines[0]) > key(printed.at(-1)) || JSON.stringify(criteria) != box.data('criteria')) {
            this.replaceLines(box, log, 'last', criteria);
            return;
        }

        for (const line of lines) {
            const next = printed.find(element => key(element) >= key(line)) ?? null;

            if (next && key(next) == key(line)) {
                this.updateLine(next, line);
            } else {
                container[0].insertBefore(line, next);
            }
        }

        container.attr('more-after', 'false');

        // Remove the oldest lines, they are loaded again if the user scrolls up
        if (container.children().length > this.maxLines) {
            this.keepPosition(box, container.children().last()[0], () => {
                container.children().slice(0, -this.maxLines / 2).remove();
            });
            container.attr('more-before', 'true');
        }

        this.scrollToBottom(box, true);
    }

    /**
     * Update a line, only modifying what has changed in it
     */
    updateLine(line, updated)
    {
        if (!line) {
            return;
        }

        morphdom(line, updated, {
            // Keep the copy icon printed when the mouse is over an element
            onBeforeNodeDiscarded: node => !$(node).is('.icon-copy, .icon-copy-top-right')
        });
    }

    /**
     * Replace the lines of a step by its first or last ones
     * @param {string} position 'first' or 'last'
     */
    replaceLines(box, log, position, criteria)
    {
        box.find('.task-sub-step-container').html(log.lines).attr({
            'more-before': String(position == 'last' && log.more),
            'more-after': String(position == 'first' && (log.more || box.attr('status') == 'running'))
        });

        box.data('criteria', JSON.stringify(criteria)).removeData('end');

        if (position == 'first') {
            this.scrollTo(box, 0);
        } else {
            this.scrollToBottom(box);
        }
    }

    /**
     * Update the search field and the filters of a step, it has none as long as it has few lines
     */
    updateToolbar(box, toolbar)
    {
        const current = box.find('.task-step-toolbar')[0];

        if (!toolbar) {
            return;
        }

        if (!current) {
            box.addClass('task-step-content-long').prepend(toolbar);
            return;
        }

        morphdom(current, toolbar.trim(), {
            // Keep the text typed by the user
            onBeforeElUpdated: element => !element.classList.contains('task-step-search')
        });
    }

    /**
     * Take into account the durations printed by the server
     */
    updateClocks()
    {
        $('.task-live-duration[elapsed]').each((index, element) => {
            const timer = element.getAttribute('timer');
            const start = Date.now() - element.getAttribute('elapsed') * 1000;

            // Ignore small differences due to the response time of the server, otherwise the duration could go back one second
            if (!this.clocks.has(timer) || Math.abs(this.clocks.get(timer) - start) > 2000) {
                this.clocks.set(timer, start);
            }

            element.removeAttribute('elapsed');
        });

        this.printDurations();
    }

    /**
     * Print the current duration of the task and of its running step
     */
    printDurations()
    {
        $('.task-live-duration').each((index, element) => {
            const duration = Math.max(0, Math.floor((Date.now() - this.clocks.get(element.getAttribute('timer'))) / 1000));
            const units = { h: Math.floor(duration / 3600), m: Math.floor(duration / 60) % 60, s: duration % 60 };

            // Same format as \Controllers\Utils\Convert::microtimeToHuman()
            const text = Object.keys(units).filter(unit => units[unit] > 0).map(unit => units[unit] + unit).join('') || '0s';

            if (element.textContent != text) {
                element.textContent = text;
            }
        });
    }

    /**
     * Update the durations, as long as the log is refreshed
     */
    tick()
    {
        if (this.isLive() && this.failures < 2) {
            this.printDurations();
        }
    }

    /**
     * Pause the follow
     * @param {string|null} step Step in which the user has scrolled up: they are only reading its previous lines, so the follow is resumed
     *                           when they go back to its end, and it is not paused for the next tasks
     */
    pause(step = null)
    {
        this.following = false;
        this.pausedStep = step;

        if (step === null) {
            mycookie.set('autoscroll', 'false');
        }

        // The user is reading the running step: do not fold it
        this.unfolded.clear();

        $('.task-step-content[status="running"]').each((index, element) => {
            const box = $(element);
            const container = box.find('.task-sub-step-container');

            if (this.isResumable(box)) {
                // The log of the step ends here until the follow is resumed, otherwise the user could never reach its end
                box.data('end', Number(container.children().last().attr('key')));
            } else {
                // Load the lines logged from now on if the user scrolls down
                container.attr('more-after', 'true');
            }
        });

        this.updateButton();
        this.schedule();
    }

    /**
     * Resume the follow
     * @param {boolean} byScroll The user is back to the end of the step in which they had scrolled up
     */
    resume(byScroll = false)
    {
        const box = $('.task-step-content[status="running"]').last();

        this.following = true;
        this.sticky = true;

        if (!byScroll) {
            mycookie.set('autoscroll', 'true');

            // The lines are not updated while some text is selected, see isSelected()
            window.getSelection().removeAllRanges();
        }

        if (box.length) {
            // Ignore the first lines that may have just been requested, see printLines()
            box.removeData('printing');

            this.toggle(box.attr('step'), true);
            this.unfolded.add(box.attr('step'));
            this.scrollToBottom(box);
        }

        this.updateButton();
        this.schedule(0);
    }

    /**
     * Pause or resume the follow (button)
     */
    toggleFollow()
    {
        if (this.following) {
            this.pause();
        } else {
            this.resume();
        }
    }

    /**
     * Update the button pausing or resuming the follow
     */
    updateButton()
    {
        $('#autoscroll-btn')
            .toggleClass('round-btn-yellow', this.following)
            .toggleClass('round-btn-green', !this.following)
            .attr('title', (this.following ? 'Disable' : 'Enable') + ' auto refresh and scroll')
            .find('.round-btn-icon').css('--icon', "url('/assets/icons/" + (this.following ? 'pause' : 'play') + ".svg')");
    }

    /**
     * Fold or unfold a step
     */
    toggle(step, open)
    {
        this.getBox(step).toggleClass('hide', !open);
        this.getHeader(step).toggleClass('step-open', open);
    }

    /**
     * The user has clicked on the header of a step: fold or unfold it
     */
    toggleStep(step)
    {
        const box = this.getBox(step);

        // From now on, only the user folds or unfolds this step
        this.unfolded.delete(step);
        this.toggle(step, box.hasClass('hide'));

        if (this.isFollowed(box)) {
            this.scrollToBottom(box);
            this.schedule(0);
        } else if (!box.hasClass('hide')) {
            // The user is reading another step than the running one
            this.sticky = false;
            this.onStepScroll(box);
        }
    }

    /**
     * Scroll the log of a step
     */
    scrollTo(box, top, smooth = false)
    {
        // A long move is not animated, as its lines would not be readable anyway
        this.animate(box[0], top, smooth && Math.abs(top - box[0].scrollTop) < box[0].clientHeight);

        box.data('top', box[0].scrollTop);
    }

    /**
     * Go to the last printed line of a step
     */
    scrollToBottom(box, smooth = false)
    {
        this.scrollTo(box, box[0].scrollHeight - box[0].clientHeight, smooth);
    }

    /**
     * Stop the scroll animations in progress, as the user is about to scroll
     */
    stopAnimations()
    {
        this.animations.forEach(animation => cancelAnimationFrame(animation));
        this.animations.clear();
    }

    /**
     * Scroll an element, with an animation unless the user does not want any (system setting)
     * The user must be able to scroll in the meantime, which the animation of the browser (scrollTo()) does not always allow
     */
    animate(element, top, smooth = true)
    {
        cancelAnimationFrame(this.animations.get(element));
        this.animations.delete(element);

        if (!smooth || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            element.scrollTop = top;
            return;
        }

        const from = element.scrollTop;
        const start = performance.now();
        let position = from;

        const move = () => {
            this.animations.delete(element);

            // The user is scrolling
            if (Math.abs(element.scrollTop - position) > 1) {
                return;
            }

            const progress = Math.min((performance.now() - start) / this.animationDuration, 1);

            // Slow down at the end of the move
            element.scrollTop = from + (top - from) * (1 - Math.pow(1 - progress, 3));
            position = element.scrollTop;

            if (progress < 1) {
                this.animations.set(element, requestAnimationFrame(move));
            }
        };

        this.animations.set(element, requestAnimationFrame(move));
    }

    /**
     * Modify the log of a step while keeping one of its lines at the same position on the screen
     */
    keepPosition(box, line, modify)
    {
        // The bottom of the line, as the first line has no top border
        const position = line.getBoundingClientRect().bottom;

        modify();

        const move = line.getBoundingClientRect().bottom - position;

        if (move != 0) {
            box[0].scrollTop += move;
            box.data('top', box[0].scrollTop);
        }
    }

    /**
     * Return the box of the running step (or of the step that has just failed) if it is followed and unfolded
     */
    getFollowedBox()
    {
        if (!this.following || (this.status != 'running' && !this.ending)) {
            return undefined;
        }

        return $('.task-step-content:not(.hide)').filter('[status="running"], [status="error"], [status="stopped"]').last()[0];
    }

    /**
     * Go down to the latest lines, unless the user has scrolled up the page
     */
    scrollPage()
    {
        const box = this.getFollowedBox();
        const hidden = box ? box.getBoundingClientRect().bottom + this.scrollTolerance - window.innerHeight : 0;

        // The page may have been shortened by a folded step, which is not a scroll made by the user
        this.pageTop = window.scrollY;

        if (this.sticky && hidden > 0) {
            this.animate(document.documentElement, window.scrollY + hidden);
        }
    }

    /**
     * The page has been scrolled, by the user or by scrollPage()
     */
    onPageScroll()
    {
        const box = this.getFollowedBox();

        if (window.scrollY < this.pageTop - this.scrollTolerance) {
            // The user scrolls up: let them read
            this.sticky = false;
        } else if (box && box.getBoundingClientRect().bottom <= window.innerHeight) {
            // The user is back to the latest lines
            this.sticky = true;
        }

        this.pageTop = this.sticky ? Math.max(this.pageTop, window.scrollY) : window.scrollY;
    }

    /**
     * The log of a step has been scrolled, by the user or by scrollTo()
     */
    onStepScroll(box)
    {
        // The step has just been folded
        if (box.hasClass('hide')) {
            return;
        }

        const top = box[0].scrollTop;
        const bottom = box[0].scrollHeight - box[0].clientHeight - top;

        if (this.isFollowed(box)) {
            if (top >= box.data('top') - this.scrollTolerance || bottom <= this.scrollTolerance) {
                box.data('top', Math.max(top, box.data('top')));
                return;
            }

            // The user scrolls up: let them read
            this.pause(box.attr('step'));
        }

        // Load the next lines before the user reaches them
        if (top < this.loadDistance) {
            this.loadLines(box, 'before');
        }

        if (bottom < this.loadDistance) {
            this.loadLines(box, 'after');
        }

        this.resumeAtBottom(box);
    }

    /**
     * Resume the follow paused by a scroll once the user is back to the end of the step
     */
    resumeAtBottom(box)
    {
        const bottom = box[0].scrollHeight - box[0].clientHeight - box[0].scrollTop;

        if (this.isResumable(box) && bottom <= this.scrollTolerance && box.find('.task-sub-step-container').attr('more-after') == 'false') {
            this.resume(true);
        }
    }

    /**
     * Load the lines of a step preceding or following those already printed
     * @param {string} position 'before' or 'after'
     */
    loadLines(box, position)
    {
        const container = box.find('.task-sub-step-container');
        const lines = container.children('.task-sub-step-content');
        const edge = position == 'before' ? lines.first() : lines.last();

        if (!edge.length || container.attr('more-' + position) != 'true' || box.data('loading-' + position)) {
            return;
        }

        box.data('loading-' + position, true);

        this.request('get-log-lines', {
            step: box.attr('step'),
            position: position,
            line: edge.attr('key'),
            // The lines printed as running may have ended since the follow has been paused
            running: this.getRunning(box),
            ...JSON.parse(box.data('criteria'))
        }).then(log => {
            const next = position == 'before' ? edge[0].previousElementSibling : edge[0].nextElementSibling;

            // The lines have been replaced (e.g. search), others have been added or the follow has been resumed in the meantime
            if (!edge[0].isConnected || next || this.isFollowed(box)) {
                return;
            }

            this.keepPosition(box, edge[0], () => {
                this.updateRunning(box, log.updated);

                if (position == 'before') {
                    edge.before(this.parseLines(log.lines));
                } else {
                    edge.after(this.parseLines(log.lines));
                }

                // Remove the lines far from those read by the user, they are loaded again if the user goes back to them
                const extra = position == 'before' ? container.children().slice(this.maxLines) : container.children().slice(0, -this.maxLines);

                if (extra.length) {
                    extra.remove();
                    container.attr(position == 'before' ? 'more-after' : 'more-before', 'true');
                }
            });

            // If the follow is going to be resumed, do not load the lines logged since the pause: it will print the latest ones
            const resumable = this.isResumable(box);
            const back = position == 'after' && resumable && Number(container.children().last().attr('key')) >= box.data('end');

            container.attr('more-' + position, String(log.more && !back));

            // Otherwise, a running step may have new lines later: look for them if the user is still scrolling down, at most every second
            if (position == 'after' && !log.more && !resumable && box.attr('status') == 'running') {
                setTimeout(() => container.attr('more-after', 'true'), this.followDelay);
            }
        }).catch(() => {
            // The lines are requested again when the user scrolls
        }).finally(() => {
            box.data('loading-' + position, false);
            this.resumeAtBottom(box);
        });
    }

    /**
     * Go to the beginning or to the end of a step (buttons)
     * @param {string} position 'first' or 'last'
     */
    goTo(box, position)
    {
        // Going to the end of the running step means following it
        if (position == 'last' && this.status == 'running' && box.attr('status') == 'running') {
            this.resume();
            return;
        }

        if (box.find('.task-sub-step-container').attr(position == 'first' ? 'more-before' : 'more-after') == 'true') {
            this.printLines(box, position);
        } else if (position == 'last') {
            this.scrollToBottom(box, true);
        } else if (this.isFollowed(box)) {
            // Without animation, otherwise the follow would be resumed at once as the user is still at the end of the step
            this.pause(box.attr('step'));
            this.scrollTo(box, 0);
        } else {
            this.scrollTo(box, 0, true);
        }
    }

    /**
     * Print the first or last lines of a step matching its current search and filter
     * @param {string} position 'first' or 'last'
     */
    printLines(box, position)
    {
        const criteria = this.getCriteria(box);
        const printing = {};

        box.data('printing', printing);

        this.request('get-log-lines', { step: box.attr('step'), position: position, ...criteria }).then(log => {
            // The user has modified the search or resumed the follow in the meantime
            if (box.data('printing') !== printing || JSON.stringify(criteria) != JSON.stringify(this.getCriteria(box))) {
                return;
            }

            // The user leaves the latest lines (button going to the top)
            if (position == 'first' && this.isFollowed(box)) {
                this.pause(box.attr('step'));
            }

            this.updateToolbar(box, log.toolbar);
            this.replaceLines(box, log, position, criteria);
        }).catch(error => {
            myalert.print(error, 'error');
        });
    }

    /**
     * Print the lines of a step matching its search and filter, that the user has just modified
     */
    search(box)
    {
        // Do not go down to the next step while the user is searching in this one
        this.sticky = this.isFollowed(box) && !this.isSearched(box);

        // The lines found may have already been printed by a refresh
        if (JSON.stringify(this.getCriteria(box)) != box.data('criteria')) {
            this.printLines(box, this.isFollowed(box) ? 'last' : 'first');
        }
    }

    /**
     * Only print the lines of a step with a specific result, or all of them if the filter is already active
     */
    filter(box, filter)
    {
        box.attr('filter', box.attr('filter') == filter ? '' : filter);
        this.search(box);
    }
}
