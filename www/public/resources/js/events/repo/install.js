/**
 *  Event: print repository installation commands on environment change
 */
$(document).on('change','#repo-install-select-env',function (e) {
    e.preventDefault();

    // Get environment name
    const env = $(this).val();

    // If no environment is selected, hide the install commands
    if (env == '') {
        $('div#repository-install-commands-container').hide();
        return;
    }

    // For each repository, print the installation commands
    $('pre.repository-install-commands').each(function () {
        var url = $(this).attr('url');
        var hostname = $(this).attr('hostname');
        var prefix = $(this).attr('prefix');
        var packageType = $(this).attr('package-type');
        var name = $(this).attr('name');
        var dist = $(this).attr('dist');
        var component = $(this).attr('component');
        var releasever = $(this).attr('releasever');
        var html = '';

        // The commands follow the signature of the snapshot clients get: the one the environment points to, or the selected one if there is none
        var block = $(this).closest('.repository-install-block');
        var served = JSON.parse(block.attr('envs') || '{}')[env];
        var signed = (served ? served.signed : block.attr('signed')) == 'true';

        // An unsigned snapshot cannot be verified: the repository is trusted as is, without the Repomanager GPG key
        block.find('.install-key-command').toggleClass('hide', !signed);
        block.find('.install-unsigned-warning').toggleClass('hide', signed);
        block.find('.install-unsigned-snapshot').text(served && served.id != block.attr('snap-ids') ? 'The snapshot of the ' + served.date : 'This snapshot');

        if (packageType == 'deb') {
            html  = 'cat << EOF > /etc/apt/sources.list.d/' + prefix + name + '-' + dist + '-' + component + '.list\n';
            html += 'deb ' + (signed ? '' : '[trusted=yes] ') + url + '/deb/' + name + '/' + dist + '/' + component + '/' + env + ' ' + dist + ' ' + component + '\n';
            html += 'EOF';
        }

        // deb822 syntax
        if (packageType == 'deb-alt') {
            html  = 'cat << EOF > /etc/apt/sources.list.d/' + prefix + name + '-' + dist + '-' + component + '.sources\n';
            html += 'Types: deb\n';
            html += 'URIs: ' + url + '/deb/' + name + '/' + dist + '/' + component + '/' + env + '\n';
            html += 'Suites: ' + dist + '\n';
            html += 'Components: ' + component + '\n';
            html += 'Enabled: yes\n';
            if (signed) {
                html += 'Signed-By: /etc/apt/keyrings/' + hostname + '.asc\n';
            } else {
                html += 'Trusted: yes\n';
            }
            html += 'EOF';
        }

        if (packageType == 'rpm') {
            html  = 'cat << EOF > /etc/yum.repos.d/' + prefix + name + '.repo\n'
            html += '['+ prefix + name + '_' + env + ']\n'
            html += 'name=' + name + ' repo on ' + hostname + '\n'
            html += 'baseurl=' + url + '/rpm/' + name + '/' + releasever + '/' + env + '\n'
            html += 'enabled=1\n'
            if (signed) {
                html += 'gpgkey=' + url + '/gpgkeys/repomanager.asc\n'
                html += 'gpgcheck=1\n'
            } else {
                html += 'gpgcheck=0\n'
            }
            html += 'EOF';
        }

        // Print the environment next to the repositories
        printEnv(env, '.repository-install-env');

        // Append the installation commands
        $(this).html(html);

        // Print the installation commands
        $('div#repository-install-commands-container').show();
    });

    // Warn if the environment does not point to the selected snapshot
    printInstallEnvWarning(env, '.repository-install-block');

    return false;
});

/**
 *  Event: select repository config format (legacy or deb822)
 */
$(document).on('change','input[type="radio"].config-format',function (e) {
    const format = $(this).val();
    const snapId = $(this).attr('snapshot-id');

    if (format == 'legacy') {
        $('.deb822-format-container[snapshot-id="' + snapId + '"]').hide();
        $('.legacy-format-container[snapshot-id="' + snapId + '"]').show();
    }

    if (format == 'deb822') {
        $('.legacy-format-container[snapshot-id="' + snapId + '"]').hide();
        $('.deb822-format-container[snapshot-id="' + snapId + '"]').show();
    }
});
