<?php if (!empty($hideSidebar)): ?>
</main>
<?php else: ?>
    </main>
</div>
<?php endif; ?>

<footer class="cr-footer">
    <div class="cr-footer-inner">
        <span>CampusRent · Student Campus Rental &amp; Marketplace</span>
        <span>Student Accounts · Marketplace · Rentals &amp; Purchases · Coins &amp; Campus Handover</span>
    </div>
</footer>

<script src="<?= e(url('assets/js/campusrent.js')) ?>"></script>
<script src="<?= e(url('assets/js/marketplace.js')) ?>"></script>
</body>
</html>