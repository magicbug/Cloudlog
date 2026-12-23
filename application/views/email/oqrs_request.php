Hi,

You got an OQRS request from <?php echo htmlspecialchars(strtoupper($callsign), ENT_QUOTES, 'UTF-8'); ?>.
<?php if ($usermessage != "") { ?>
The user entered the following message:

<?php echo htmlspecialchars($usermessage, ENT_QUOTES, 'UTF-8')."\n"; ?>
<?php } ?>

Please log into your Cloudlog and process it.

Regards,

Cloudlog.
