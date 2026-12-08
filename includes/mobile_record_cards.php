<?php
// The card list shares the table's records and delegates actions to its existing controls.
function renderMobileRecordList(array $cards, string $empty, ?string $create = null): void
{
    if (!$cards): ?>
        <div class="record-list-empty"><p><?= e($empty) ?></p>
            <?php if ($create): ?><button type="button" class="btn btn-secondary" data-record-create="<?= e($create) ?>">Create <?= e(ucfirst($create)) ?></button><?php endif; ?>
        </div>
        <?php return;
    endif; ?>
    <ul class="record-list">
        <?php foreach ($cards as $card):
            $isLog = isset($card['time']);
            $title = $card['title'];
            $key = $card['key'] ?? '';
            $meta = array_filter($card['meta'] ?? [], static fn($value) => $value !== '' && $value !== null && $value !== '—' && $value !== '-');
            ?>
            <li class="record-card<?= $isLog ? ' record-card--log' : '' ?><?= isset($card['tenants']) ? ' record-card--room' : '' ?>" <?= $key !== '' ? 'data-record-key="'.e($key).'"' : '' ?>>
            <?php if ($isLog): ?>
                <button type="button" class="record-card__hit" data-record-expand aria-expanded="false" aria-label="Details for <?= e($card['badge'].' by '.$title) ?>"></button>
                <div class="record-card__line"><span class="record-card__badge"><?= e($card['badge']) ?></span><time datetime="<?= e($card['time']->format(DATE_ATOM)) ?>" data-record-relative><?= e($card['time']->format('M j, H:i')) ?></time></div>
                <div class="record-card__title"><?= e($title) ?></div>
                <?php if ($meta): ?><p class="record-card__meta"><?= e(implode(' · ', $meta)) ?></p><?php endif; ?>
                <?php if ($card['description'] !== ''): ?><p class="record-card__description"><?= e($card['description']) ?></p><?php endif; ?>
                <dl class="record-card__details" hidden>
                    <?php if ($card['email']): ?><div><dt>Email</dt><dd><a href="mailto:<?= e($card['email']) ?>"><?= e($card['email']) ?></a></dd></div><?php endif; ?>
                    <?php if ($card['ip']): ?><div><dt>IP address</dt><dd><?= e($card['ip']) ?></dd></div><?php endif; ?>
                    <div><dt>Timestamp</dt><dd><?= e($card['time']->format('Y-m-d H:i:s')) ?></dd></div>
                </dl>
            <?php else: ?>
                <?php if (isset($card['photo'])): ?>
                    <div class="record-card__photo" aria-hidden="true"><?php if ($card['photo']): ?><img src="<?= e($card['photo']) ?>" width="56" height="56" loading="lazy" alt=""><?php else: ?><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="m3 10 9-7 9 7v10H3zM9 20v-7h6v7"/></svg><?php endif; ?></div>
                <?php elseif (isset($card['initials'])): ?><span class="record-card__avatar" aria-hidden="true"><?= e($card['initials']) ?></span><?php endif; ?>
                <div class="record-card__body">
                    <div class="record-card__heading"><a class="record-card__title" data-record-view href="<?= e($card['url']) ?>" title="<?= e($title) ?>"><?= e($title) ?></a><?php if (!empty($card['ref'])): ?><span class="record-card__meta"><?= e($card['ref']) ?></span><?php endif; ?></div>
                    <?php if ($meta || !empty($card['tag'])): ?><p class="record-card__meta" title="<?= e(implode(' · ', $meta)) ?>"><?= e(implode(' · ', $meta)) ?><?php if (!empty($card['tag'])): ?> <span class="record-card__tag"><?= e($card['tag']) ?></span><?php endif; ?></p><?php endif; ?>
                    <?php if (!empty($card['temporaryRelocation'])): ?><span class="relocation-badge">Relocated from <?= e($card['temporaryRelocation']) ?></span><?php endif; ?>
                    <?php if (!empty($card['badge']) || isset($card['value'])): ?><div class="record-card__line"><?php if (!empty($card['badge'])): ?><span class="record-card__badge<?= isset($card['availabilityTone']) ? ' room-availability room-availability--'.e($card['availabilityTone']) : (!empty($card['critical']) ? ' record-card__badge--critical' : '') ?>"><?= e($card['badge']) ?></span><?php endif; ?><?php if (isset($card['value'])): ?><strong class="record-card__value"><?= e($card['value']) ?></strong><?php endif; ?><?php if (!empty($card['email'])): ?><span class="record-card__meta" title="<?= e($card['email']) ?>"><?= e($card['email']) ?></span><?php endif; ?></div><?php endif; ?>
                    <?php if (isset($card['tenants'])): ?>
                        <div class="room-roster-mobile"><strong>Boarders</strong><strong>Room due date</strong>
                            <?php foreach ($card['tenants'] ?: ['—'] as $i=>$name): ?>
                                <span><?php if (isset($card['tenantIds'][$i])): ?><small class="muted">#<?= (int)$card['tenantIds'][$i] ?></small> <?php endif; ?><?= e($name) ?> <?php if (!empty($card['rosterBadges'][$i])): ?><span class="relocation-badge"><?= e($card['rosterBadges'][$i]) ?></span><?php endif; ?></span><span><?= e($card['dates'][$i] ?? ($i === 0 ? '—' : '')) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if (!empty($card['menu'])): ?><button type="button" class="record-card__menu" data-record-menu aria-haspopup="dialog" aria-label="Actions for <?= e($title) ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button><?php endif; ?>
                <?php if (!empty($card['payment'])): ?><div class="record-card__footer"><a class="btn btn-secondary" href="<?= e($card['payment']) ?>">View payments</a></div><?php endif; ?>
                <?php if (!empty($card['pending'])): ?><div class="record-card__footer booking-decision-actions"><button class="btn btn-secondary booking-accept-action" type="button" data-record-action=".booking-accept-action"><?= e($card['acceptLabel']) ?></button><button class="btn btn-secondary record-card__reject" type="button" data-record-action="button[value=reject]">Reject</button></div><?php endif; ?>
            <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php }
