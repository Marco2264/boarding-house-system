<?php
require_once __DIR__.'/includes/app.php';
requireLogin();
$admin = currentUser()['role'] === 'admin';
pageStart('Help', false, false, topbarTitle: true);
?>
<section class="card system-guide" aria-labelledby="guide-title">
    <h2 id="guide-title">System guide</h2>
    <?php if (userCan('manage_rooms')): ?>
    <details>
        <summary>Check room availability</summary>
        <p>Open <a href="<?= APP_BASE ?>/rooms/index.php">Rooms</a> and search by room name. “1/2 available” means one of two spaces is open. The Boarders column shows who is staying there.</p>
        <?php if ($admin): ?><p>Choose <strong>Create Room</strong> to set the capacity, monthly price and billing type. Choose <strong>Publish</strong> in the room’s actions to list it for public reservations.</p><?php endif; ?>
    </details>
    <?php endif; ?>
    <?php if (userCan('manage_clients')): ?>
    <details>
        <summary>Find a boarder or change their room</summary>
        <p>Open <a href="<?= APP_BASE ?>/boarders/index.php">Boarders</a>, search by name and select the boarder to see their profile and room assignment.</p>
        <p>For a transfer, open the boarder’s actions, choose <strong>Manage Room</strong>, then <strong>Browse Rooms</strong>. Select a destination and review when its rate will take effect before confirming.</p>
    </details>
    <?php endif; ?>
    <?php if (userCan('manage_bookings')): ?>
    <details>
        <summary>Review a reservation</summary>
        <p>Find the applicant in <a href="<?= APP_BASE ?>/bookings/index.php">Bookings</a> and open the request to check the room and applicant details.</p>
        <?php if ($admin): ?><p>Choose <strong>Accept</strong> to assign the booked space or <strong>Reject</strong> to decline the request. Review the confirmation before continuing.</p><?php endif; ?>
    </details>
    <?php endif; ?>
    <?php if (userCan('collect_payments')): ?>
    <details>
        <summary>Record rent or an advance payment</summary>
        <p><strong>Per room</strong> means boarders share one bill. <strong>Per occupant</strong> means each boarder has a separate balance.</p>
        <p>In <a href="<?= APP_BASE ?>/payments/index.php">Payments</a>, open <strong>Outstanding bills</strong>, choose <strong>Collect payment</strong> and check the boarder, room and billing period. For shared rent, select who paid. Enter the amount received, review the change and remaining balance, then confirm.</p>
        <p>When the current room bill shows <strong>Paid</strong>, select <strong>Pay in advance</strong> to see the next period before recording another payment.</p>
        <p>For a boarder who moved out owing rent, open their actions in <strong>Boarders</strong> and choose <strong>Collect outstanding balance</strong>. Enter the amount received and confirm. The action disappears once the final bills are paid.</p>
    </details>
    <?php endif; ?>
    <?php if ($admin): ?>
    <details>
        <summary>Relocate boarders during maintenance</summary>
        <p>In <a href="<?= APP_BASE ?>/rooms/index.php">Rooms</a>, edit the original room and turn on <strong>Under maintenance</strong>. Choose the boarders and their temporary destinations, then save. Their current bills stay with the original room.</p>
        <p>When the room reopens, turn maintenance off. Choose <strong>Return</strong> or <strong>Stay permanently</strong> for each boarder and save. A permanent move uses the destination rate starting with the next billing period.</p>
    </details>
    <details>
        <summary>Move a boarder out and review a refund</summary>
        <p>Choose <strong>Move Out</strong> from the boarder’s actions. If the boarder has a refundable payment, select <strong>Refund rent payment</strong> only when returning that money. Review the amount before confirming the departure.</p>
        <p>For a shared ₱2,000 bill, refunding one boarder’s ₱300 leaves ₱300 due when the other boarder has paid ₱1,700. Moving out without a refund keeps the full ₱2,000 credited.</p>
    </details>
    <details>
        <summary>Review sales and export receipts</summary>
        <p>Open <a href="<?= APP_BASE ?>/dashboard.php">Sales Overview</a>. Search for a boarder, room or payment ID, choose the date range and select <strong>Apply</strong>. Choose <strong>Export CSV</strong> to download the filtered sales list. Net sales are the amount paid minus refunds.</p>
    </details>
    <details>
        <summary>Manage staff and review activity</summary>
        <p>Use <a href="<?= APP_BASE ?>/admin/users/index.php">Users &amp; Staff</a> to manage accounts and permissions. Open <a href="<?= APP_BASE ?>/admin/audits/index.php">Activity Logs</a> to see who performed an action and when.</p>
    </details>
    <?php endif; ?>
    <details>
        <summary>Update your account or switch themes</summary>
        <p>Open your account menu and choose <strong>Settings</strong> to update your name, username, email or password. Use the sun or moon button beside notifications to switch between light and dark mode.</p>
    </details>
</section>
<?php pageEnd(); ?>
