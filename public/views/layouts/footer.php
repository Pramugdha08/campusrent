```php
<?php if (!empty($hideSidebar)): ?>
</main>
<?php else: ?>
    </main>
</div>
<?php endif; ?>

<footer class="cr-footer">
    <div class="cr-footer-inner">
        <span>CampusRent · Student Campus Rental &amp; Marketplace</span>
        <span>Auth &amp; Profile (M1/M2) · Marketplace (M3/M4) · Coins (M7) · Handover (M8) · Database (M9)</span>
    </div>
</footer>

<script src="<?= e(url('assets/js/campusrent.js')) ?>"></script>
<script src="<?= e(url('assets/js/marketplace.js')) ?>"></script>
</body>
</html>
```