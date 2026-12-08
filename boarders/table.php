<?php if (!defined('APP_BASE')) exit;
$sharedBillsByRoom = [];
$mobileCards = [];
$isClientDirectory = !empty($mobileBoarderDirectory);
$showActions = $showBoarderActions ?? true;
$columnCount = 6 + ($showActions ? 1 : 0);
?>
<div class="table-card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col" class="record-number">ID</th>
                    <th>Name</th>
                    <th>Room</th>
                    <?php if (!empty($mobileBoarderDirectory)): ?><th scope="col"<?= $longestFirst ? ' aria-sort="descending"' : '' ?>><a href="?<?= e(http_build_query(['q'=>$q,'filter'=>$selection ?? '', 'sort'=>'months'])) ?>">Months<?= $longestFirst ? ' ↓' : '' ?></a></th><?php endif; ?>
                    <th>Mobile number</th>
                    <th>Classification</th>
                    <?php if (!$isClientDirectory): ?><th>Balance</th><?php endif; ?>
                    <?php if ($showActions): ?><th>Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="<?= $columnCount ?>">
                            <div class="empty-state">
                                <p><?= e($boarderEmptyMessage ?? 'No boarders found matching your query.') ?></p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($rows as $r):
                    if (!$isClientDirectory) {
                        $roomId = (int)$r['billed_room_id'];
                        $shared = $roomId && $r['billing_type'] === 'per_room' ? ($sharedBillsByRoom[$roomId] ??= roomCurrentBill($pdo, $roomId)) : null;
                        $balance = $shared && $shared['due'] && !$shared['balance'] ? 0 : moneyCents((string)$r['outstanding']);
                    }
                    $duration = boardingDuration($r['first_move_in'], $r['boarded_until']);
                    $url = APP_BASE.'/boarders/view.php?id='.(int)$r['id'];
                    $originName = $r['origin_name'] ?? (!empty($r['temporary_from_room_id']) ? '#'.$r['temporary_from_room_id'] : null);
                    $roomLabel = $r['room_name'] ?? '';
                    $mobileCards[] = ['key'=>'client-'.(int)$r['id'], 'title'=>$r['full_name'], 'url'=>$url,
                        'meta'=>['ID '.(int)$r['id'], $roomLabel, $duration['label'] ?? '', !empty($duration['ended']) ? 'Moved out' : '', trim($r['contact_number'] ?? '')], 'tag'=>ucfirst($r['boarder_type']),
                        'temporaryRelocation'=>$originName, 'menu'=>$showActions];
                ?>
                <tr class="boarder-row" data-record-source="client-<?= (int)$r['id'] ?>" data-boarder-row="<?= APP_BASE ?>/boarders/view.php?id=<?= (int)$r['id'] ?>">
                    <td class="record-number"><?= (int)$r['id'] ?></td>
                    <td><a class="boarder-profile-link" href="<?= APP_BASE ?>/boarders/view.php?id=<?= (int)$r['id'] ?>" aria-label="Open profile for <?= e($r['full_name']) ?>"><strong><?= e($r['full_name']) ?></strong></a></td>
                    <td><span class="client-table-room-name" title="<?= e($roomLabel) ?>"><?= e($roomLabel !== '' ? $roomLabel : '—') ?></span> <?php if (!empty($r['temporary_from_room_id'])): ?><span class="relocation-badge">Relocated from <?= e($originName) ?></span><?php endif; ?></td>
                    <?php if (!empty($mobileBoarderDirectory)): ?>
                        <td><?php if ($duration): ?><span title="<?= e($duration['since']) ?>"><?= e($duration['label']) ?></span><?php if ($duration['ended']): ?><div class="muted">Moved out</div><?php endif; ?><?php else: ?>—<?php endif; ?></td>
                    <?php endif; ?>
                    <td><?= e(trim($r['contact_number'] ?? '') ?: '—') ?></td>
                    <td><?= e(ucfirst($r['boarder_type'])) ?></td>
                    <?php if (!$isClientDirectory): ?><td><?= peso(decimalMoney($balance)) ?></td><?php endif; ?>
                    <?php if ($showActions): ?>
                    <td class="actions">
                        <button type="button" class="room-table-more" data-boarder-actions popovertarget="boarder-actions-<?= (int)$r['id'] ?>" aria-label="Actions for <?= e($r['full_name']) ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg></button>
                        <div id="boarder-actions-<?= (int)$r['id'] ?>" class="room-table-menu" popover>
                            <?php if (userCan('collect_payments')): ?><a href="<?= APP_BASE ?>/payments/index.php?tenant=<?= (int)$r['id'] ?>">View balance</a><?php endif; ?>
                            <?php if ($isClientDirectory && !empty($duration['ended']) && $r['has_departure_balance'] && userCan('collect_payments')): ?>
                            <a href="<?= APP_BASE ?>/payments/index.php?boarder_id=<?= (int)$r['id'] ?>&amp;departure=1">Collect outstanding balance</a>
                            <?php endif; ?>
                            <a href="<?= APP_BASE ?>/boarders/view.php?id=<?= (int)$r['id'] ?>&amp;manage_room=1#room-management"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m3 10 9-7 9 7v11H3zM9 21v-8h6v8"/></svg>Manage Room</a>
                            <a href="<?= APP_BASE ?>/boarders/view.php?id=<?= (int)$r['id'] ?>#edit-profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3zM14 5l5 5"/></svg>Edit</a>
                            <?php if ((currentUser()['role'] ?? '') === 'admin'): ?>
                            <form class="boarder-moveout-action">
                                <button type="button" class="room-menu-delete" data-boarder-moveout="<?= (int)$r['id'] ?>" data-boarder-name="<?= e($r['full_name']) ?>" data-assigned-date="<?= e($r['assigned_at'] ?? '') ?>" <?= $r['room_id'] ? '' : 'disabled' ?>><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H4v14h5M14 8l4 4-4 4M8 12h12"/></svg>Move Out</button>
                            </form>
                            <form method="post" action="<?= APP_BASE ?>/boarders/delete.php" data-delete-boarder="<?= e($r['full_name']) ?>">
                                <?php csrfField(); ?><input type="hidden" name="boarder_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="room-menu-delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>Delete</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php if (!empty($mobileBoarderDirectory)) renderMobileRecordList($mobileCards, $q !== '' ? 'No matching boarders.' : 'No boarders yet.', $q === '' && (currentUser()['role'] ?? '') === 'admin' ? 'boarder' : null); ?>
