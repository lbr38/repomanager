/**
 *  Open websocket connection with server
 *  A new connection is opened when it is closed (e.g. restart of the websocket server): after 1 second if the connection
 *  was opened, otherwise after a delay doubled at each failed attempt, up to 1 minute
 *  @param {number} retryDelay Delay before the next attempt if this connection cannot be opened, in milliseconds
 */
function websocket_client(retryDelay = 1000)
{
    let opened = false;

    const server = window.location.host;

    // If the target server uses https, then use wss://
    if (window.location.protocol == 'https:') {
        var path = 'wss://' + server + '/ws';
    } else {
        var path = 'ws://' + server + '/ws';
    }

    const socket = new WebSocket(path);

    // Handle connection open
    socket.onopen = function (event) {
        opened = true;
        console.log('Websocket connection opened at ' + path);

        // Send connection type to server
        message = JSON.stringify({
            'connection-type': 'browser-client'
        });

        sendMessage(message);
    };

    // Handle received message
    socket.onmessage = function (event) {
        // Parse message
        message = JSON.parse(event.data);

        // If message type is reload-container, then reload container
        if (message.type == 'reload-container') {
            mycontainer.reload(message.container);
        }
    };

    // Handle connection close
    socket.onclose = function (event) {
        console.log('Websocket connection closed with ' + server);

        // If the connection was closed cleanly
        if (event.wasClean) {
            console.log('Websocket connection with ' + server + ' closed (code=' + event.code + ' reason=' + event.reason + ')');

        // If the connection was closed unexpectedly
        // For example, the server process was killed or network problems occurred
        } else {
            console.log('Websocket connection with ' + server + ' closed unexpectedly');
        }

        // Open a new connection
        const delay = opened ? 1000 : retryDelay;

        console.log('Websocket connection with ' + server + ': new attempt in ' + (delay / 1000) + ' second(s)');

        setTimeout(function () {
            websocket_client(Math.min(delay * 2, 60000));
        }, delay);
    };

    function sendMessage(message)
    {
        socket.send(message);
    }
}

/**
 *  Slide div by class name or Id and save state in sessionStorage
 *  @param {*} name
 */
function slide(name)
{
    /**
     *  Get element display state (display: none or display: block/grid etc...)
     */
    var state = $(name).css('display');

    /**
     *  Open or close element
     */
    $(name).slideToggle('fast');

    /**
     *  If element was hidden (display: none) then it is now opened
     */
    if (state == 'none') {
        sessionStorage.setItem(name + '/opened', 'true');
    } else {
        /**
         *  Else it was opened and is now closed
         */
        sessionStorage.setItem(name + '/opened', 'false');
    }
}

/**
 *  Print OS icon image
 */
function printOsIcon(os = '', os_family = '')
{
    if (!empty(os)) {
        if (os.toLowerCase() == 'centos') {
            return '<img src="/assets/icons/products/centos.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/rocky/i)) {
            return '<img src="/assets/icons/products/rockylinux.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/alma/i)) {
            return '<img src="/assets/icons/products/almalinux.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/oracle/i)) {
            return '<img src="/assets/icons/products/oracle.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/fedora/i)) {
            return '<img src="/assets/icons/products/fedora.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/redhat/i)) {
            return '<img src="/assets/icons/products/redhat.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/debian|armbian/i)) {
            return '<img src="/assets/icons/products/debian.png" class="icon-np" title="' + os + '">';
        } else if (os.toLowerCase().match(/ubuntu|kubuntu|xubuntu|mint/i)) {
            return '<img src="/assets/icons/products/ubuntu.png" class="icon-np" title="' + os + '">';
        }
    }

    /**
     *  If OS could not be found and OS family is specified
     */
    if (!empty(os_family)) {
        if (os_family.toLowerCase().match(/debian|ubuntu|kubuntu|xubuntu|armbian|mint/i)) {
            return '<img src="/assets/icons/products/debian.png" class="icon-np" title="' + os + '">';
        } else if (os_family.toLowerCase().match(/rhel|centos|fedora/i)) {
            return '<img src="/assets/icons/products/redhat.png" class="icon-np" title="' + os + '">';
        }
    }

    /**
     *  Else return generic icon
     */
    return '<img src="/assets/icons/products/tux.png" class="icon-np" title="' + os + '">';
}

/**
 *  Return GET parameters as object (array)
 */
function getGetParams()
{
    /**
     *  Get current URL and GET parameters
     */
    let url = new URL(window.location.href)
    let params = new URLSearchParams(url.search);
    let entries = params.entries();

    /**
     *  Parse and convert to object
     *  For each GET param, add key and value to the object
     */
    let array = {}
    for (let entry of entries) { // each 'entry' is a [key, value]
        let [key, val] = entry;

        /**
         *  If key ends with '[]' then it's an array
         */
        if (key.endsWith('[]')) {
            // clean up the key
            key = key.slice(0,-2);
            (array[key] || (array[key] = [])).push(val)
        /**
         *  Else it's a normal parameter
         */
        } else {
            array[key] = val;
        }
    }

    return array;
}

/**
 * Return true if the value is empty
 */
function empty(value)
{
    // Check if the value is null or undefined
    if (value == null) {
        return true;
    }

    // Check if the value is a string and is empty
    if (typeof value === 'string' && value.trim() === '') {
        return true;
    }

    // Check if the value is an empty array
    if (Array.isArray(value) && value.length === 0) {
        return true;
    }

    // Check if the value is an empty object
    if (typeof value === 'object' && Object.keys(value).length === 0) {
        return true;
    }

    // Check if the value is a number and is NaN
    if (typeof value === 'number' && isNaN(value)) {
        return true;
    }

    // If none of the above conditions are met, the value is not empty
    return false;
}

/**
 * Print environment tag with color, in task form
 * Environment colors must be set in localStorage
 * @param {*} env
 * @param {*} selector
 */
function printEnv(env, selector)
{
    // Default: outlined style with subtle gray
    var color = '#c0d0e2';
    var border = '1.5px solid #c0d0e2';
    var background = 'transparent';

    // Check if the environment color is set in localStorage
    if (localStorage.getItem('env/' + env) !== null) {
        var definition = JSON.parse(localStorage.getItem('env/' + env));

        if (definition.background && definition.background !== '#ffffff') {
            // Use configured color for border and text (outlined style)
            color = definition.background;
            border = '1.5px solid ' + definition.background;
        }
    }

    // Generate element (env is set as text to avoid HTML injection)
    var span = $('<span>', { class: 'env' }).text(env).css({
        'background-color': background,
        'color': color,
        'border': border
    });

    // Print environment
    $(selector).empty().append('⸺', span);
}

/**
 * Installation panels: warn if the selected environment does not point to the selected snapshot(s)
 * Each installation block holds the environments of its repository or mirror (envs attribute: JSON env => {id, date})
 * and the Id(s) of the selected snapshot(s) (snap-ids attribute, comma separated)
 * @param {*} env
 * @param {*} blockSelector
 */
function printInstallEnvWarning(env, blockSelector)
{
    $(blockSelector).each(function () {
        var envs = JSON.parse($(this).attr('envs') || '{}');
        var snapIds = ($(this).attr('snap-ids') || '').split(',');
        var envName = $('<span>').text(env).html();
        var message = '';

        if (!(env in envs)) {
            message = 'Environment <b>' + envName + '</b> does not point to any snapshot: this URL is not available to clients until the environment is pointed to a snapshot.';
        } else if (!snapIds.includes(String(envs[env].id))) {
            message = 'Environment <b>' + envName + '</b> points to the snapshot of the <b>' + $('<span>').text(envs[env].date).html() + '</b>, not to the selected snapshot: clients will get the snapshot of the ' + $('<span>').text(envs[env].date).html() + '.';
        }

        $(this).find('.install-env-warning p').html(message);
        $(this).find('.install-env-warning').toggleClass('hide', message == '');
    });
}
