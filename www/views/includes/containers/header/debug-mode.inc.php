<div class="reloadable-container width-100" container="header/debug-mode">
    <?php
    if (IS_ADMIN && \Controllers\App\DebugMode::enabled()) : ?>
        <section class="section-main">
            <div class="div-generic-blue flex column-gap-10">
                <img src="/assets/icons/build.svg" class="icon-np lowopacity-cst" />

                <div class="flex-1 min-width-0">
                    <h6 class="margin-top-0">DEBUG MODE</h6>
                    <p class="note">Debug mode is enabled and displays additional information on the interface. It can be disabled in <a href="/settings#debug-mode" class="note-app-link">Settings > Debug mode</a>.</p>

                    <?php
                    if (!empty($_SESSION)) {
                        echo '<h6>SESSION DATA</h6>';
                        echo '<pre class="codeblock copy">';
                        echo htmlspecialchars(print_r($_SESSION, true));
                        echo '</pre>';
                    }
                    if (!empty($_POST)) {
                        echo '<h6>POST DATA</h6>';
                        echo '<pre class="codeblock copy">';
                        echo htmlspecialchars(print_r($_POST, true));
                        echo '</pre>';
                    }
                    if (!empty($_GET)) {
                        echo '<h6>GET DATA</h6>';
                        echo '<pre class="codeblock copy">';
                        echo htmlspecialchars(print_r($_GET, true));
                        echo '</pre>';
                    } ?>
                </div>
            </div>
        </section>
        <?php
    endif ?>
</div>
