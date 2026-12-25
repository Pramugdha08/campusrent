<?php
/**
 * Campus Handovers List View (M8 Handover Management)
 *
 * Intentionally does NOT display handover codes in this list view.
 * Codes are revealed only on the authorized individual handover detail page.
 */
/** @var array<int, array<string, mixed>> $handovers */
/** @var int $studentId */
/** @var int $eligibleCount */
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Campus Handovers</h1>
        <p class="cr-page-subtitle">Coordinate physical meeting locations, times, and 6-character exchange verification codes on campus.</p>
    </div>
    <a href="<?= e(url('handover.php?action=create')) ?>" class="cr-btn cr-btn-primary">
        Schedule handover<?= $eligibleCount > 0 ? ' (' . $eligibleCount . ')' : '' ?>
    </a>
</div>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Scheduled exchanges</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($handovers) ?> <?= count($handovers) === 1 ? 'handover' : 'handovers' ?></span>
    </div>

    <?php if ($handovers === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No handovers scheduled</h3>
            <p class="cr-empty-text">
                Once a rental request is accepted or a purchase is confirmed, schedule a campus meeting point and generate your unique 6-character verification code.
            </p>
            <a href="<?= e(url('handover.php?action=create')) ?>" class="cr-btn cr-btn-teal">Schedule a handover</a>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Transaction</th>
                        <th scope="col">Meeting location</th>
                        <th scope="col">Date &amp; time</th>
                        <th scope="col">Your role</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($handovers as $row): ?>
                        <?php
                        $isVerified = $row['verified_at'] !== null;
                        $isCodeHolder = (int) $row['code_holder_id'] === $studentId;
                        $refType = (string) $row['ref_type'];
                        $roleLabel = $refType === 'Rental'
                            ? ($isCodeHolder ? 'Renter (show code)' : 'Owner (verify code)')
                            : ($isCodeHolder ? 'Buyer (show code)' : 'Seller (verify code)');
                        $dateFormatted = date('d M Y', strtotime((string) $row['handover_date']));
                        $timeFormatted = date('h:i A', strtotime((string) $row['handover_time']));
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary"><?= e($row['item_name']) ?></div>
                                <div class="cr-cell-secondary cr-mono">
                                    <?= e($refType . ' #' . (int) $row['ref_id']) ?>
                                </div>
                            </td>
                            <td><?= e($row['location']) ?></td>
                            <td style="white-space: nowrap;">
                                <div><?= e($dateFormatted) ?></div>
                                <div class="cr-cell-secondary"><?= e($timeFormatted) ?></div>
                            </td>
                            <td style="color: var(--cr-text-muted); font-size: 0.85rem;">
                                <?= e($roleLabel) ?>
                            </td>
                            <td>
                                <?php if ($isVerified): ?>
                                    <span class="cr-badge cr-badge-credit">Verified</span>
                                <?php else: ?>
                                    <span class="cr-badge cr-badge-pending">Pending verification</span>
                                <?php endif; ?>
                            </td>
                            <td class="cr-text-right">
                                <a href="<?= e(url('handover.php?action=view&id=' . (int) $row['id'])) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">
                                    <?= $isVerified ? 'View details' : ($isCodeHolder ? 'View code' : 'Verify code') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
