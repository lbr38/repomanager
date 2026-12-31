class Environment
{
    /**
     *  Add a new environment
     */
    add()
    {
        ajaxRequest(
            // Controller:
            'environment',
            // Action:
            'add',
            // Data:
            {
                name: $('input[type="text"][name="add-env-name"]').val(),
                color: $('input[type="color"][name="add-env-color"]').val()
            },
            // Print success alert:
            true,
            // Print error alert:
            true,
            // Reload containers (an error is displayed when there is no environment):
            ['header/general-error-messages']
        ).then(function () {
            return mylayout.reloadContentById('envs-container');
        }).then(function () {
            // Update the warning icon of the section
            settingsLayout.apply();
        });
    }

    /**
     *  Edit environments
     */
    edit()
    {
        var envs = [];

        $('div#current-envs').find('.env-line').each(function () {
            envs.push({
                name: $(this).find('input[type="text"][name="env-name"]').val(),
                color: $(this).find('input[type="color"][name="env-color"]').val(),
                protected: $(this).find('img.env-protection').attr('protected')
            });
        });

        ajaxRequest(
            // Controller:
            'environment',
            // Action:
            'edit',
            // Data:
            {
                envs: envs,
            },
            // Print success alert:
            true,
            // Print error alert:
            true
        ).then(function () {
            mylayout.reloadContentById('envs-container');
        });
    }

    /**
     *  Protect or unprotect an environment, saved immediately
     */
    protect(id, state)
    {
        return ajaxRequest(
            // Controller:
            'environment',
            // Action:
            'protect',
            // Data:
            {
                id: id,
                protected: state
            },
            // Print success alert:
            true,
            // Print error alert:
            true
        );
    }

    /**
     *  Delete an environment
     */
    delete(id)
    {
        ajaxRequest(
            // Controller:
            'environment',
            // Action:
            'delete',
            // Data:
            {
                id: id,
            },
            // Print success alert:
            true,
            // Print error alert:
            true,
            // Reload containers (an error is displayed when there is no environment):
            ['header/general-error-messages']
        ).then(function () {
            return mylayout.reloadContentById('envs-container');
        }).then(function () {
            // Update the warning icon of the section
            settingsLayout.apply();
        });
    }
}
