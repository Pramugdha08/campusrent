<?php
/**
 * Rentals List View (M5 Rental Module)
 * Shows the signed-in student's outgoing rentals (as renter) and incoming requests (as owner).
 */
/** @var int $studentId */
/** @var CampusRent\Models\RentalRequest[] $myRentals */
/** @var CampusRent\Models\RentalRequest[] $incomingRequests */
$rentalBadgeClass = static function (string $status): string {
    return match ($status) {
        'Rented', 'Returned' => 'cr-badge-credit',
        'Requested', 'Accepted', 'AwaitingHandover' => 'cr-badge-pending',
        'Rejected', 'Cancelled' => 'cr-badge-debit',
        default => 'cr-badge-neutral',
    };
};
?>
<div class="cr-page-header">
    <div>
        <h1 class="cr-page-title">Rentals</h1>
        <p class="cr-page-subtitle">Track items you are renting and respond to incoming rental requests for your listed items.</p>
    </div>
    <a href="<?= e(url('rentals.php?action=create')) ?>" class="cr-btn cr-btn-primary">New rental request</a>
</div>

<section class="cr-summary-row" aria-label="Rental summary">
    <div class="cr-summary-card cr-summary-card--primary">
        <div class="cr-summary-label">Total rental activity</div>
        <div class="cr-summary-value"><?= number_format(count($myRentals) + count($incomingRequests)) ?></div>
        <div class="cr-summary-meta">Requests as renter and owner</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">My rentals (as renter)</div>
        <div class="cr-summary-value"><?= number_format(count($myRentals)) ?></div>
        <div class="cr-summary-meta">Items you requested or borrowed</div>
    </div>

    <div class="cr-summary-card">
        <div class="cr-summary-label">Incoming requests (as owner)</div>
        <div class="cr-summary-value"><?= number_format(count($incomingRequests)) ?></div>
        <div class="cr-summary-meta">Requests for items you own</div>
    </div>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">My rentals (as renter)</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($myRentals) ?> <?= count($myRentals) === 1 ? 'request' : 'requests' ?></span>
    </div>

    <?php if ($myRentals === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No outgoing rentals yet</h3>
            <p class="cr-empty-text">
                Submit a rental request for an available campus item to see its status, handover details, and return progress here.
            </p>
            <a href="<?= e(url('rentals.php?action=create')) ?>" class="cr-btn cr-btn-teal">Request a rental</a>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Request</th>
                        <th scope="col">Dates</th>
                        <th scope="col">Cost</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myRentals as $req): ?>
                        <?php
                        $statusValue = $req->getStatus()->value;
                        $startFormatted = date('d M Y', strtotime($req->getStartDate()));
                        $returnFormatted = date('d M Y', strtotime($req->getReturnDate()));
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary cr-mono">Rental #<?= (int) $req->getId() ?></div>
                                <div class="cr-cell-secondary">Item #<?= (int) $req->getItemId() ?> · Owner #<?= (int) $req->getOwnerId() ?></div>
                            </td>
                            <td style="white-space: nowrap;">
                                <div><?= e($startFormatted) ?> &ndash; <?= e($returnFormatted) ?></div>
                                <div class="cr-cell-secondary"><?= (int) $req->getDays() ?> <?= (int) $req->getDays() === 1 ? 'day' : 'days' ?></div>
                            </td>
                            <td style="white-space: nowrap;">
                                <span class="cr-cell-primary"><?= number_format($req->getCost()) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($rentalBadgeClass($statusValue)) ?>"><?= e($statusValue) ?></span>
                            </td>
                            <td class="cr-text-right">
                                <a href="<?= e(url('rentals.php?action=view&id=' . (int) $req->getId())) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">View details</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="cr-card">
    <div class="cr-card-header">
        <h2 class="cr-card-title">Incoming requests (as owner)</h2>
        <span class="cr-badge cr-badge-neutral"><?= count($incomingRequests) ?> <?= count($incomingRequests) === 1 ? 'request' : 'requests' ?></span>
    </div>

    <?php if ($incomingRequests === []): ?>
        <div class="cr-empty">
            <h3 class="cr-empty-title">No incoming rental requests</h3>
            <p class="cr-empty-text">
                When another student requests to rent one of your items, you can review, accept, reject, verify handover, and confirm returns here.
            </p>
        </div>
    <?php else: ?>
        <div class="cr-table-wrap">
            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Request</th>
                        <th scope="col">Dates</th>
                        <th scope="col">Earnings</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="cr-text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($incomingRequests as $req): ?>
                        <?php
                        $statusValue = $req->getStatus()->value;
                        $startFormatted = date('d M Y', strtotime($req->getStartDate()));
                        $returnFormatted = date('d M Y', strtotime($req->getReturnDate()));
                        ?>
                        <tr>
                            <td>
                                <div class="cr-cell-primary cr-mono">Rental #<?= (int) $req->getId() ?></div>
                                <div class="cr-cell-secondary">Item #<?= (int) $req->getItemId() ?> · Renter #<?= (int) $req->getRenterId() ?></div>
                            </td>
                            <td style="white-space: nowrap;">
                                <div><?= e($startFormatted) ?> &ndash; <?= e($returnFormatted) ?></div>
                                <div class="cr-cell-secondary"><?= (int) $req->getDays() ?> <?= (int) $req->getDays() === 1 ? 'day' : 'days' ?></div>
                            </td>
                            <td style="white-space: nowrap;">
                                <span class="cr-cell-primary"><?= number_format($req->getCost()) ?> coins</span>
                            </td>
                            <td>
                                <span class="cr-badge <?= e($rentalBadgeClass($statusValue)) ?>"><?= e($statusValue) ?></span>
                            </td>
                            <td class="cr-text-right">
                                <a href="<?= e(url('rentals.php?action=view&id=' . (int) $req->getId())) ?>" class="cr-btn cr-btn-secondary cr-btn-sm">
                                    <?= $statusValue === 'Requested' ? 'Review request' : 'View details' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
