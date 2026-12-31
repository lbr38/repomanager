class System {
    constructor() {
        // Last request, and next one
        this.cpuUsageRequest = null;
        this.cpuUsageTimeout = null;

        // Number of consecutive failures
        this.cpuUsageFailures = 0;

        // Date of the last measure, and number of consecutive times it has not changed
        this.cpuUsageDate = null;
        this.cpuUsageUnchanged = 0;
    }

    /**
     *  Display the CPU usage and keep it up to date
     */
    watchCpuUsage() {
        // Refresh it as soon as the user comes back to the page
        $(document).off('visibilitychange.cpu-usage').on('visibilitychange.cpu-usage', () => {
            if (!document.hidden) {
                this.refreshCpuUsage();
            }
        });

        this.refreshCpuUsage();
    }

    /**
     *  Refresh the CPU usage every 5 seconds, or every minute when the page is in the background
     */
    refreshCpuUsage() {
        // Schedule the next refresh first, so that an error can never stop them
        clearTimeout(this.cpuUsageTimeout);
        this.cpuUsageTimeout = setTimeout(() => this.refreshCpuUsage(), document.hidden ? 60000 : 5000);

        // Do not pile up requests if the server is slow to respond
        if (this.cpuUsageRequest === null || this.cpuUsageRequest.state() !== 'pending') {
            this.getCpuUsage();
        }
    }

    /**
     *  Get the CPU usage and update the display
     *  Value can be retrieved from: /resources/monitoring/cpu-usage, it is measured every 5 seconds by the monitoring service
     */
    getCpuUsage() {
        this.cpuUsageRequest = $.ajax({
            url: '/resources/monitoring/cpu-usage',
            method: 'GET',
            dataType: 'text',
            timeout: 10000,
        }).done((data, textStatus, jqXHR) => {
            const value = Math.round(parseFloat(data));
            const date  = jqXHR.getResponseHeader('Last-Modified');

            this.cpuUsageUnchanged = (date !== null && date === this.cpuUsageDate) ? this.cpuUsageUnchanged + 1 : 0;
            this.cpuUsageDate = date;

            // The value is not a number, or has not been measured again for 2 minutes (the monitoring service is stopped)
            if (isNaN(value) || this.cpuUsageUnchanged >= 24) {
                this.failCpuUsage();
                return;
            }

            this.cpuUsageFailures = 0;
            this.printCpuUsage(value);
        }).fail(() => {
            this.failCpuUsage();
        });
    }

    /**
     *  The CPU usage could not be retrieved: keep the last value displayed, unless it happens 3 times in a row
     */
    failCpuUsage() {
        this.cpuUsageFailures++;

        if (this.cpuUsageFailures === 3) {
            console.error('Failed to fetch CPU usage.');
            this.printCpuUsage(null);
        }
    }

    /**
     *  Print the CPU usage
     *  @param {number|null} value  CPU usage (%), null to print an error
     */
    printCpuUsage(value) {
        let color = 'green';

        if (value > 30 && value <= 70) {
            color = 'yellow';
        } else if (value > 70 || value === null) {
            color = 'red';
        }

        $('#cpu-usage-loading').remove();

        if ($('#cpu-usage-icon').length === 0) {
            $('#cpu-usage-container').append('<span id="cpu-usage-icon" class="round-item"></span>');
        }

        $('#cpu-usage').text(value === null ? 'Error' : value + '%');

        $('#cpu-usage-icon')
            .removeClass('bkg-green bkg-yellow bkg-red')
            .addClass('bkg-' + color);
    }
}
