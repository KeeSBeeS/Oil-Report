<?php use App\Core\View;
/** @var array $entries */ ?>

<div class="page-head">
    <div>
        <h1>Audit log</h1>
        <p class="sub">The 300 most recent actions. Useful when a client queries a report.</p>
    </div>
</div>

<div class="card">
    <?php if (empty($entries)): ?>
        <div class="empty"><strong>Nothing logged yet</strong></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>Detail</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($entries as $a): ?>
                    <tr>
                        <td class="mono tiny nowrap"><?= View::e(date('Y-m-d H:i:s', strtotime((string) $a['created_at']))) ?></td>
                        <td>
                            <?= View::e($a['full_name'] ?? 'System') ?>
                            <?php if (!empty($a['email'])): ?>
                                <div class="tiny muted"><?= View::e($a['email']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge--<?= str_contains((string) $a['action'], 'fail') ? 'critical' : 'neutral' ?>">
                                <?= View::e(str_replace('_', ' ', (string) $a['action'])) ?>
                            </span>
                        </td>
                        <td class="muted tiny">
                            <?= View::e($a['entity'] ?? '—') ?>
                            <?= $a['entity_id'] ? '#' . (int) $a['entity_id'] : '' ?>
                        </td>
                        <td class="tiny muted"><?= View::e(mb_substr((string) ($a['detail'] ?? ''), 0, 120)) ?></td>
                        <td class="mono tiny muted">
                            <?php
                            $ip = $a['ip'] ?? null;
                            echo $ip ? View::e((string) @inet_ntop($ip)) : '—';
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
