<p class="sr-only" id="session-warning-announcement" role="status"></p>
<aside class="session-warning" id="session-warning" hidden aria-label="Session status"
       data-remaining="<?= $sessionWarning['remaining'] ?>" data-warning="<?= $sessionWarning['warning'] ?>"
       data-extendable="<?= $sessionWarning['extendable'] ? 'true' : 'false' ?>"
       data-status-url="<?= e($sessionStatusUrl) ?>" data-csrf="<?= e($sessionCsrf) ?>">
    <p data-session-message></p>
    <div class="session-warning-actions">
        <button type="button" class="btn btn-primary" data-session-extend hidden>Stay signed in</button>
        <a class="btn btn-primary" href="<?= e($sessionSignIn) ?>" target="_blank" rel="noopener noreferrer" data-session-sign-in hidden>Sign in again</a>
    </div>
</aside>
<script src="static/js/session-warning.js" defer></script>
