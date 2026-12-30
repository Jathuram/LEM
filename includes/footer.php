<?php
$footerBrand = setting('site_name', 'EMS');
$footerNote  = setting('footer_note', 'Luxury Event Planning & Management — Sri Lanka. Weddings, birthdays, engagements & corporate galas.');
$footerLoc   = setting('contact_location', 'Colombo & Islandwide, Sri Lanka');
$footerPhone = setting('contact_phone', '+94 11 234 5678');
$footerEmail = setting('contact_email', 'concierge@aurelia.test');
$footerUser  = current_user();
?>
  </div>
  <footer class="site-footer">
    <div class="container footer-inner">
      <div>
        <a href="index.php" class="brand footer-brand">
          <span class="brand-mark" aria-hidden="true"><?= e(strtoupper(substr($footerBrand, 0, 1))) ?></span>
          <span class="brand-text"><?= e($footerBrand) ?></span>
        </a>
        <p class="muted small" style="max-width:42ch; margin-top:0.5rem; margin-bottom:0;"><?= e($footerNote) ?></p>
      </div>
      <div>
        <p class="footer-heading">Explore</p>
        <div class="footer-links">
          <a href="index.php">Home</a>
          <a href="about.php">About</a>
          <a href="services.php">Services</a>
          <a href="packages.php">Packages</a>
          <a href="gallery.php">Gallery</a>
          <a href="contact.php">Contact</a>
        </div>
      </div>
      <div>
        <p class="footer-heading">Studio</p>
        <p class="muted small" style="margin-bottom:0.35rem;"><?= e($footerLoc) ?></p>
        <p class="muted small" style="margin-bottom:0.35rem;"><?= e($footerPhone) ?></p>
        <p class="muted small" style="margin-bottom:0;"><?= e($footerEmail) ?></p>
      </div>
    </div>
    <div class="container footer-bottom">
      <span>HNDIT3022 — Web Programming &middot; All estimates in LKR (Asia/Colombo)</span>
      <span>
        <?php if ($footerUser && $footerUser['role'] === 'admin'): ?>
          <a href="admin.php">Admin Control</a>
        <?php else: ?>
          <a href="login.php">Staff / Admin Login</a>
        <?php endif; ?>
      </span>
    </div>
  </footer>

  <?php
  $waDigits = preg_replace('/\D+/', '', $footerPhone);
  if ($waDigits === '') {
      $waDigits = '94112345678';
  }
  $waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode('Hello ' . $footerBrand . ', I would like to inquire about event planning packages.');
  ?>
  <a href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="whatsapp-float" aria-label="Chat on WhatsApp" title="Chat with us on WhatsApp">
    <svg viewBox="0 0 32 32" width="26" height="26" aria-hidden="true" fill="currentColor">
      <path d="M16.02 3C8.84 3 3 8.82 3 15.98c0 2.29.6 4.53 1.74 6.5L3 29l6.71-1.76a13 13 0 0 0 6.31 1.62h.01c7.17 0 13-5.82 13-12.98C29.03 8.82 23.2 3 16.02 3zm7.58 18.42c-.32.9-1.88 1.73-2.59 1.83-.66.09-1.5.13-2.42-.16-.56-.18-1.27-.42-2.19-.81-3.85-1.66-6.36-5.54-6.55-5.8-.19-.26-1.56-2.08-1.56-3.97 0-1.89.99-2.82 1.34-3.2.35-.38.77-.48 1.02-.48.26 0 .51 0 .74.01.24.01.55-.09.87.66.32.77 1.09 2.66 1.18 2.85.1.19.16.42.03.67-.13.26-.19.42-.38.64-.19.22-.4.5-.58.67-.19.19-.39.4-.17.78.22.38 1 1.65 2.15 2.67 1.48 1.32 2.72 1.73 3.1 1.92.38.19.61.16.83-.1.22-.26.96-1.12 1.22-1.5.26-.38.51-.32.86-.19.35.13 2.24 1.06 2.62 1.25.38.19.64.29.74.45.1.16.1.93-.22 1.83z"/>
    </svg>
    <span class="whatsapp-label">WhatsApp</span>
  </a>
  <script>
    document.querySelectorAll('.password-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var input = document.getElementById(btn.getAttribute('data-target'));
        if (!input) return;
        var showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        btn.textContent = showing ? '👁️' : '🙈';
        btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      });
    });
  </script>
</body>
</html>
