<?php if (!defined('APP_BASE')) exit; ?>
<dialog id="boarder-moveout-dialog" class="move-out-dialog" aria-labelledby="boarder-moveout-title">
    <header class="move-out-header"><div><h2 id="boarder-moveout-title">Move Out</h2><p data-moveout-name></p></div><button type="button" class="move-out-close" data-close-boarder-moveout aria-label="Close move-out form"><svg class="close-cross" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m3 3 10 10M13 3 3 13"/></svg></button></header>
    <form method="post" action="<?= APP_BASE ?>/boarders/room_action.php" class="move-out-form">
        <?php csrfField(); ?><input type="hidden" name="boarder_id"><input type="hidden" name="action" value="end"><input type="hidden" name="refund_quote">
        <div class="move-out-fields">
            <label>Reason (Optional)<textarea name="move_out_reason" rows="3" maxlength="1000"></textarea></label>
            <label class="move-out-refund-returned" hidden><input type="checkbox" name="refund_payment" value="1" disabled> Refund rent payment</label>
            <div class="alert error" data-moveout-unpaid hidden></div>
            <label class="move-out-unpaid-override" hidden><input type="checkbox" name="override_unpaid" value="1" disabled> Admin override: allow move-out with unpaid balance</label>
        </div>
        <footer class="move-out-footer"><button type="button" class="btn-secondary" data-close-boarder-moveout>Cancel</button><button type="submit" class="btn-danger">Confirm Move Out</button></footer>
    </form>
</dialog>
