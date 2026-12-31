<?php
if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    header('Location: index.php');
    exit;
}
?>
<footer class="site-footer" role="contentinfo">
  <div class="site-footer-inner">
    <div class="footer-col footer-brand-col">
      <a class="footer-brand" href="index.php">Grandview House</a>
      <p class="footer-desc">
        Boutique hotel rooms, guest records, and reservation management with live availability checks and double-booking protection.
      </p>
    </div>

    <div class="footer-col">
      <h3 class="footer-heading">Navigation</h3>
      <ul class="footer-links">
        <li><a href="index.php">Rooms &amp; Dashboard</a></li>
        <li><a href="booking_form.php">New Booking</a></li>
        <li><a href="bookings_list.php">Bookings List</a></li>
        <li><a href="customers.php">Customers</a></li>
        <li><a href="room_upload.php">Upload Room Photo</a></li>
        <li><a href="tables.php">Database Tables</a></li>
      </ul>
    </div>

    <div class="footer-col">
      <h3 class="footer-heading">Front Desk</h3>
      <p class="footer-detail">142 Harbor Avenue, Seaside District</p>
      <p class="footer-detail mono">+1 (555) 014-8820</p>
      <p class="footer-detail">reservations@grandview-demo.example</p>
      <p class="footer-detail">Check-in 3:00 PM · Check-out 11:00 AM</p>
    </div>
  </div>

  <div class="site-footer-bottom">
    <p>&copy; <?= date('Y') ?> Grandview House. All rights reserved.</p>
    <p class="footer-note">Demo hotel booking application using sample data.</p>
  </div>
</footer>
