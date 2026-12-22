class Modal
{
    /**
     * Printing an empty modal with loading indicator.
     */
    loading()
    {
        mylayout.printLoading();

        var html = '<div class="modal-window-container modal-loading">'
            + '<div class="modal-window">'
            + '<div class="modal-window-title">'
            + '<h4 class="margin-0">Loading...</h4>'
            + '</div>'
            + '<div class="modal-window-content flex justify-center align-item-center height-100">'
            + '<img src="/assets/icons/loading.svg" class="icon-np icon-large" />'
            + '</div>'
            + '</div>'
            + '</div>';

        // Append the modal window to the body
        $('body').append(html);
    }

    /**
     * Close the modal with loading indicator, when there is nothing to print (e.g. the request has failed).
     */
    closeLoading()
    {
        $('.modal-window-container.modal-loading').remove();

        mylayout.hideLoading();
    }

    /**
     * Escape HTML special characters of the given string
     * @param {*} string
     */
    escape(string)
    {
        return String(string).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    /**
     * Escape the lines of the given text and color the [ERR] and [WRN] ones, for a <pre> tag
     * @param {*} content
     */
    formatLines(content)
    {
        // Escape HTML entities first to prevent XML/HTML tags from being interpreted by the browser,
        // then apply [ERR]/[WRN] coloring
        return content.split('\n').map((line) => {
            const escaped = this.escape(line);
            if (escaped.includes('[ERR]')) {
                return '<span class="redtext font-size-12">' + escaped + '</span>';
            }
            if (escaped.includes('[WRN]')) {
                return '<span class="yellowtext font-size-12">' + escaped + '</span>';
            }

            return escaped;
        }).join('\n');
    }

    /**
     * Print a modal window with the given content and title, return its id.
     * @param {*} content
     * @param {*} title
     * @param {*} inPre
     */
    print(content, title, inPre = true)
    {
        mylayout.printLoading();

        // Generate random number id for the modal
        const id = Math.random().toString(36).substring(2, 15);

        // Remove existing modal loading window if any
        $('.modal-window-container.modal-loading').remove();

        // Generate content
        var html = '<div class="modal-window-container" modal="' + id + '">'
            + '<div class="modal-window">'
            + '<div class="modal-window-title">'
            + '<h4 class="margin-0">' + this.escape(title) + '</h4>'
            + '<span class="modal-window-close-btn" modal="' + id + '"><img title="Close" class="close-btn lowopacity" src="/assets/icons/close.svg" /></span>'
            + '</div>'
            + '<div class="modal-window-content">';

        // If content must be wrapped in a <pre> tag
        if (inPre) {
            html += '<pre class="codeblock copy">' + this.formatLines(content) + '</pre>';
        } else {
            html += content;
        }

        html += '</div>'
            + '<div class="modal-window-scroll-btns hide">'
            + '<button class="pagination-btn modal-window-top-btn" title="Go to the top" modal="' + id + '"><span>❮</span></button>'
            + '<button class="pagination-btn modal-window-bottom-btn" title="Go to the bottom" modal="' + id + '"><span>❯</span></button>'
            + '</div>'
            + '</div>'
            + '</div>';

        // Append the modal window to the body
        $('body').append(html);

        this.updateScrollBtns(id);

        mylayout.hideLoading();

        return id;
    }

    /**
     * Return the elements of the given modal window that can scroll (its content, and the <pre> tag it may contain)
     * @param {*} id
     */
    scrollables(id)
    {
        return $('.modal-window-container[modal="' + id + '"]').find('.modal-window-content, .modal-window-content pre').toArray().filter(function (element) {
            return element.scrollHeight > element.clientHeight + 1;
        });
    }

    /**
     * Show the go to the top/bottom buttons of the given modal window only if its content can scroll
     * @param {*} id
     */
    updateScrollBtns(id)
    {
        $('.modal-window-container[modal="' + id + '"] .modal-window-scroll-btns').toggleClass('hide', this.scrollables(id).length == 0);
    }

    /**
     * Scroll the content of the given modal window to the top or to the bottom
     * @param {*} id
     * @param {*} direction top or bottom
     */
    scroll(id, direction)
    {
        this.scrollables(id).forEach(function (element) {
            element.scrollTop = (direction == 'top') ? 0 : element.scrollHeight;
        });
    }
}