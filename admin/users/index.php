<?php
require_once __DIR__.'/../../includes/app.php';
requireRole('admin');
$q=substr(textValue($_GET,'q'),0,150);
$term='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
$users=dbAll($pdo,"SELECT id,name,username,email,role,permissions,status,created_at FROM users WHERE username NOT LIKE 'deleted:%' AND (name LIKE ? ESCAPE '!' OR username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR role LIKE ? ESCAPE '!') ORDER BY created_at DESC,id DESC",[$term,$term,$term,$term]);
$viewer=currentUser();
pageStart('Users & Staff', false, false, topbarTitle: true);
?>
<div class="system-directory">
<div class="users-toolbar">
    <form method="get" role="search" data-user-search>
        <input type="search" name="q" aria-label="Search users" placeholder="Search..." value="<?= e($q) ?>">
        <button type="submit" class="btn system-directory-search">Search</button>
    </form>
    <a class="btn" href="#create-user" data-open-create-user aria-haspopup="dialog" aria-controls="create-user-dialog"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Create User</a>
</div>
<div data-user-results>
<?php $mobileCards = []; ?>
<div class="table-card users-table"><div class="table-wrap"><table>
<thead><tr><th scope="col" class="record-number">ID</th> <th>Name</th><th>Email</th><th>Role</th><th>Permissions</th><th>Created</th><th>Actions</th></tr></thead>
<tbody>
<?php if(!$users): ?><tr><td colspan="7"><div class="empty-state">No users found.</div></td></tr><?php endif; ?>
<?php foreach($users as $account): $own=(int)$account['id']===(int)$viewer['id'];
    $accountPerms = is_string($account['permissions'] ?? null) && $account['permissions'] !== ''
        ? json_decode($account['permissions'], true) : null;
    if (!is_array($accountPerms)) $accountPerms = array_keys(availableStaffPermissions());
    $permSummary = $account['role'] === 'admin' ? 'Full access' : (count($accountPerms) . ' / ' . count(availableStaffPermissions()) . ' enabled');
    $initials = '';
    foreach (array_slice(preg_split('/\s+/u', trim($account['name'])) ?: [], 0, 2) as $part) $initials .= mb_substr($part, 0, 1);
    $mobileCards[] = ['key'=>'user-'.(int)$account['id'], 'title'=>$account['name'], 'url'=>'edit.php?id='.(int)$account['id'],
        'initials'=>mb_strtoupper($initials), 'meta'=>['ID '.(int)$account['id'], $account['username'] !== '' ? '@'.$account['username'] : ''],
        'badge'=>$account['status']==='inactive' ? 'Inactive' : ($account['role']==='admin' ? 'Administrator' : 'Staff'), 'email'=>$account['email'], 'menu'=>true];
?>
<tr data-record-source="user-<?= (int)$account['id'] ?>" data-user-fields="<?= e(json_encode(['name'=>$account['name'],'username'=>$account['username'],'email'=>$account['email'],'status'=>$account['status'],'role'=>$account['role'],'permissions'=>$accountPerms], JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
<td class="record-number"><?= (int)$account['id'] ?></td><td><div class="users-identity"><span class="user-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($account['name'],0,1))) ?></span><div><a class="users-name" data-open-edit-user aria-haspopup="dialog" href="edit.php?id=<?= (int)$account['id'] ?>"><?= e($account['name']) ?></a><?php if($own): ?><span class="users-you">You</span><?php endif; ?><div class="users-username"><?= e($account['username']) ?><?= $account['status']==='inactive' ? ' (Inactive)' : '' ?></div></div></div></td>
<td><?= e($account['email'] ?: '-') ?></td>
<td><?= $account['role']==='admin' ? 'Administrator' : 'Staff' ?></td>
<td><span class="muted"><?= e($permSummary) ?></span></td>
<td class="users-date"><?= date('M j, Y',strtotime($account['created_at'])) ?></td>
<td class="actions">
<button type="button" class="room-table-more" data-user-menu popovertarget="user-menu-<?= (int)$account['id'] ?>" aria-label="Actions for <?= e($account['name']) ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg></button>
<div id="user-menu-<?= (int)$account['id'] ?>" class="room-table-menu" popover>
<a data-open-edit-user aria-haspopup="dialog" href="edit.php?id=<?= (int)$account['id'] ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m16 3 5 5L8 21H3v-5L16 3zM14 5l5 5"/></svg>Edit</a>
<?php if(!$own): ?>
<form method="post" action="action.php" data-user-action="delete" data-user-name="<?= e($account['name']) ?>"><?php csrfField(); ?><input type="hidden" name="id" value="<?= (int)$account['id'] ?>"><input type="hidden" name="action" value="delete"><button type="submit" class="room-menu-delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg>Delete</button></form>
<?php endif; ?>
</div>
</td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php renderMobileRecordList($mobileCards, $q !== '' ? 'No matching users.' : 'No users yet.', $q === '' ? 'user' : null); ?>
</div>
</div>
<?php (static function() {
    $id=0; $v=['name'=>'','username'=>'','email'=>'','role'=>'staff','permissions'=>array_keys(availableStaffPermissions())];
    require __DIR__.'/create_modal.php';
})(); ?>
<script src="<?= APP_BASE ?>/assets/js/create-user.js?v=<?= filemtime(__DIR__.'/../../assets/js/create-user.js') ?>" defer></script>
<script src="<?= APP_BASE ?>/assets/js/users.js?v=<?= filemtime(__DIR__.'/../../assets/js/users.js') ?>" defer></script>
<?php pageEnd(); ?>
