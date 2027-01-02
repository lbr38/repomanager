<div class="task-sub-step-content" key="<?= $line['Id'] ?>" status="<?= $line['Status'] ?>">
    <div>
        <?php
        if ($line['Status'] == 'running') {
            echo '<img src="/assets/icons/loading.svg" class="icon-np" />';
        }

        if ($line['Status'] == 'completed') {
            echo '<img src="/assets/icons/check.svg" class="icon-np" />';
        }

        if ($line['Status'] == 'warning') {
            echo '<img src="/assets/icons/warning.svg" class="icon-np" />';
        }

        if ($line['Status'] == 'stopped') {
            echo '<img src="/assets/icons/warning-red.svg" class="icon-np" />';
        }

        if ($line['Status'] == 'error') {
            echo '<img src="/assets/icons/error.svg" class="icon-np" />';
        } ?>
    </div>

    <div class="flex column-gap-10 justify-space-between">
        <div>
            <h6 class="margin-top-0"><?= htmlspecialchars((string) $line['Title'], ENT_QUOTES, 'UTF-8', false) ?></h6>

            <?php
            /**
             *  The title (above) and the command outputs ('pre' messages) are plain text: they are escaped here, without encoding twice the values already escaped when written.
             *  Notes and other messages can contain HTML built by Repomanager: values coming from outside (upstream repositories, file names...) are escaped when written.
             */
            if (!empty($line['Note'])) {
                echo '<p class="note">' . $line['Note'] . '</p>';
            }

            foreach ($line['Output'] as $outputDetails) {
                $type = $outputDetails['type'];
                $message = $outputDetails['message'];

                if ($type == 'note') {
                    echo '<p class="note">' . $message . '</p>';
                } else if ($type == 'warning') {
                    echo '<p class="yellowtext">' . $message . '</p>';
                } else if ($type == 'error') {
                    echo '<p class="redtext">' . $message . '</p>';
                } else if ($type == 'pre') {
                    echo '<pre class="codeblock copy">' . htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8', false) . '</pre>';
                } else {
                    echo '<p>' . $message . '</p>';
                }
            }

            // If the task was stopped by the user, add an additional message
            if ($line['Status'] == 'stopped') {
                echo '<p>Task stopped by the user</p>';
            } ?>
        </div>

        <div class="task-sub-step-time">
            <p class="lowopacity-cst font-size-12">
                <?php
                if (!empty($line['Start'])) {
                    echo \Controllers\Utils\Convert::microtimeToTime($line['Start']);
                }

                // Most of the sub-steps end at once (e.g. packages), only the duration of the others is printed
                if ($line['Duration'] >= 1) {
                    echo ' - took ' . \Controllers\Utils\Convert::microtimeToHuman($line['Duration']);
                } ?>
            </p>
        </div>
    </div>
</div>
