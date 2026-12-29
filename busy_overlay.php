<?php
/**
 * WBCE Update-Assistent – busy_overlay.php
 *
 * Spinner overlay for buttons that start a long request (unpacking, core
 * update script). Blocks a second submit. Use in the page body:
 *   $busyText = '...'; $busySubtext = '...'; include __DIR__ . '/busy_overlay.php';
 *   <form ... onsubmit="return wbupBusy(this)">
 * For a scripted submit call wbupBusy(form) before form.submit().
 *
 * @module    wbce_updater
 * @version   1.2.1
 * @license   GNU General Public License
 */
defined('WB_PATH') or die("This file can't be accessed directly!");
?>
<style>
    .wbup-busy {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.6);
        z-index: 9999;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        text-align: center;
        padding: 20px;
    }
    .wbup-busy.active {
        display: flex;
    }
    .wbup-busy-spinner {
        width: 52px;
        height: 52px;
        border: 5px solid rgba(255, 255, 255, 0.3);
        border-top-color: #fff;
        border-radius: 50%;
        animation: wbup-spin 0.8s linear infinite;
    }
    @keyframes wbup-spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) {
        .wbup-busy-spinner { animation: none; border-top-color: rgba(255, 255, 255, 0.3); }
    }
    .wbup-busy-text {
        margin-top: 18px;
        color: #fff;
        font-size: 17px;
        font-weight: bold;
    }
    .wbup-busy-subtext {
        margin-top: 8px;
        color: #fff;
        font-size: 14px;
    }
</style>
<div id="wbup-busy" class="wbup-busy" role="status" aria-live="polite">
    <div class="wbup-busy-spinner" aria-hidden="true"></div>
    <div class="wbup-busy-text"></div>
    <div class="wbup-busy-subtext"></div>
</div>
<script>
    function wbupBusy(form) {
        if (form.getAttribute('data-wbup-sent')) {
            return false;   // already on its way: ignore a second click
        }
        form.setAttribute('data-wbup-sent', '1');
        var button = form.querySelector('button[type="submit"]');
        if (button) {
            button.setAttribute('aria-disabled', 'true');
            button.style.opacity = '0.6';
            button.style.cursor = 'wait';
        }
        var overlay = document.getElementById('wbup-busy');
        // Filled only now, so the live region announces it
        overlay.querySelector('.wbup-busy-text').textContent = <?php echo json_encode((string)$busyText); ?>;
        overlay.querySelector('.wbup-busy-subtext').textContent = <?php echo json_encode((string)$busySubtext); ?>;
        overlay.classList.add('active');
        return true;
    }
    // Back button (bfcache): show the page usable again
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) {
            return;
        }
        document.getElementById('wbup-busy').classList.remove('active');
        var forms = document.querySelectorAll('form[data-wbup-sent]');
        for (var i = 0; i < forms.length; i++) {
            forms[i].removeAttribute('data-wbup-sent');
            var button = forms[i].querySelector('button[type="submit"]');
            if (button) {
                button.removeAttribute('aria-disabled');
                button.style.opacity = '';
                button.style.cursor = '';
            }
        }
    });
</script>
