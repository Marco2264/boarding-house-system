<dialog id="management-settings" class="management-settings" aria-labelledby="management-settings-title">
    <header class="management-settings-header">
        <h2 id="management-settings-title">Settings</h2>
        <form method="dialog">
            <button type="submit" class="management-settings-close" aria-label="Close settings" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </form>
    </header>
    <div class="management-settings-content">
        <iframe title="Settings" data-settings-src="<?= APP_BASE ?>/account/profile.php?settings=1"></iframe>
    </div>
</dialog>
