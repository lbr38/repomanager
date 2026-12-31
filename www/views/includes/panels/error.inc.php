<section class="section-main slide-panel">
    <div class="flex justify-end">
        <img src="/assets/icons/close.svg" class="slide-panel-close-btn lowopacity" slide-panel="<?= $panel ?>" title="Close" />
    </div>

    <div class="div-generic-blue accent-red flex column-gap-10 margin-top-15">
        <img src="/assets/icons/error.svg" class="icon-np" />

        <div class="flex-1 min-width-0">
            <h6 class="margin-top-0">PANEL LOADING ERROR</h6>
            <p class="wrapanywhere"><?= htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8', false) ?></p>
            <p class="note">An error occurred while trying to load the <code><?= $panel ?></code> panel.</p>
            <?php
            // The trace contains the server paths: only displayed to administrators, or in debug mode
            if ((IS_ADMIN or \Controllers\App\DebugMode::enabled()) and !empty($e->getTraceAsString())) {
                echo '<pre class="codeblock copy margin-top-10">' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
            } ?>
        </div>
    </div>
</section>
