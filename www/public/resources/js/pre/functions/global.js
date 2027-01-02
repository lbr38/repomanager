/**
 * Execute an ajax request
 * @param {*} controller
 * @param {*} action
 * @param {*} additionalData
 * @param {*} reloadContainers
 * @param {*} execOnSuccess function to execute on success, called with the response
 * @param {*} execOnError function to execute on error, called with the response
 */
function ajaxRequest(controller, action, additionalData = null, printSuccessAlert = true, printErrorAlert = true, reloadContainers = null, execOnSuccess = null, execOnError = null)
{
    /**
     *  Default data
     */
    var data = {
        sourceUrl: window.location.href,
        sourceUri: window.location.pathname,
        controller: controller,
        action: action,
    };

    /**
     *  If additional data is specified, merge it with default data
     */
    if (additionalData != null) {
        data = $.extend(data, additionalData);
    }

    /**
     *  For debug only
     */
    // console.log(data);

    return new Promise((resolve, reject) => {
        /**
         *  Ajax request
         */
        $.ajax({
            type: "POST",
            url: "/ajax/controller.php",
            data: data,
            dataType: "json",
            success: function (data, textStatus, jqXHR) {
                /**
                 *  Retrieve and print success message
                 */
                jsonValue = jQuery.parseJSON(jqXHR.responseText);

                /**
                 *  Print success message
                 */
                // Print alert
                if (printSuccessAlert === true) {
                    myalert.print(jsonValue.message, 'success');
                }
                // Print to console
                if (printSuccessAlert == 'console') {
                    console.log(jsonValue.message);
                }

                /**
                 *  Reload containers if specified
                 */
                if (reloadContainers != null) {
                    for (let i = 0; i < reloadContainers.length; i++) {
                        mycontainer.reload(reloadContainers[i]);
                    }
                }

                /**
                 *  Execute function if specified
                 */
                if (typeof execOnSuccess === 'function') {
                    execOnSuccess(jsonValue);
                }

                resolve('Ajax request executed successfully');
            },

            error: function (jqXHR, textStatus, thrownError) {
                /**
                 *  Retrieve and print error message
                 *  There is none if the server could not be reached or did not return a valid response (e.g. fatal error, proxy error)
                 */
                try {
                    jsonValue = jQuery.parseJSON(jqXHR.responseText);
                } catch (error) {
                    jsonValue = { message: jqXHR.status == 0 ? 'The server could not be reached' : 'Unexpected response from the server (HTTP ' + jqXHR.status + ')' };
                }

                /**
                 *  Print error message
                 */
                // Print alert
                if (printErrorAlert === true) {
                    myalert.print(jsonValue.message, 'error');
                }
                // Print to console
                if (printErrorAlert == 'console') {
                    console.log(jsonValue.message);
                }

                /**
                 *  Execute function if specified
                 */
                if (typeof execOnError === 'function') {
                    execOnError(jsonValue);
                }

                // Reject promise with error message
                reject(jsonValue.message);
            },
        });
    });
}
