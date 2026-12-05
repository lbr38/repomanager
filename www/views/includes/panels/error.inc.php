<section class="section-main slide-panel">
    <div class="div-generic-blue margin-15">
        <h6 class="margin-top-0">PANEL LOADING ERROR</h6>

        <p class="note">An error occurred while trying to load <code><?= $panel ?></code> panel: <?= htmlspecialchars(strtolower($e->getMessage()), ENT_QUOTES, 'UTF-8', false) ?></p>
        <?php
        // The trace contains the server paths: only displayed to administrators, or in debug mode
        if ((IS_ADMIN or \Controllers\App\DebugMode::enabled()) and !empty($e->getTraceAsString())) {
            echo '<pre class="codeblock copy margin-top-10">' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
        } ?>
    </div>
</section>
