<div class="reloadable-container width-100" container="header/debug-mode">
    <?php
    if (IS_ADMIN && \Controllers\App\DebugMode::enabled()) : ?>
        <section class="section-main">
            <div class="div-generic-blue">
                <div class="flex align-item-center column-gap-5">
                    <img src="/assets/icons/build.svg" class="icon-mediumopacity" />
                    <p class="note">Debug mode enabled.</p>
                </div>

                <?php
                if (!empty($_SESSION)) {
                    echo '<h6>SESSION data</h6>';
                    echo '<pre class="codeblock copy">';
                    echo htmlspecialchars(print_r($_SESSION, true));
                    echo '</pre>';
                }
                if (!empty($_POST)) {
                    echo '<h6>POST data</h6>';
                    echo '<pre class="codeblock copy">';
                    echo htmlspecialchars(print_r($_POST, true));
                    echo '</pre>';
                }
                if (!empty($_GET)) {
                    echo '<h6>GET data</h6>';
                    echo '<pre class="codeblock copy">';
                    echo htmlspecialchars(print_r($_GET, true));
                    echo '</pre>';
                } ?>
            </div>
        </section>
        <?php
    endif ?>
</div>
