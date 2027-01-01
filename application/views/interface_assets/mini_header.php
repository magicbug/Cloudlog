<!doctype html>
<html lang="en">
  <head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <!-- Bootstrap CSS -->
    <?php if($this->optionslib->get_theme()) {
		$mini_theme = $this->optionslib->get_theme();
		$mini_general_ver = file_exists(FCPATH . 'assets/css/general.css') ? '?v=' . filemtime(FCPATH . 'assets/css/general.css') : '';
		$mini_overrides_path = FCPATH . 'assets/css/' . $mini_theme . '/overrides.css';
		$mini_overrides_ver = file_exists($mini_overrides_path) ? '?v=' . filemtime($mini_overrides_path) : '';
	?>
		<link rel="stylesheet" href="<?php echo base_url(); ?>assets/css/<?php echo $mini_theme;?>/bootstrap.min.css">
		<link rel="stylesheet" href="<?php echo base_url(); ?>assets/css/general.css<?php echo $mini_general_ver; ?>">
		<link rel="stylesheet" href="<?php echo base_url(); ?>assets/css/<?php echo $mini_theme;?>/overrides.css<?php echo $mini_overrides_ver; ?>">
	<?php } ?>
    <link rel="stylesheet" href="<?php echo base_url(); ?>assets/fontawesome/css/all.min.css">

	   <link rel="stylesheet" href="<?php echo base_url(); ?>assets/css/jquery.fancybox.min.css" />

    <?php
    $load_leaflet = in_array($this->uri->segment(1), [NULL, '', 'dashboard', 'logbook', 'logbookadvanced', 'gridmap', 'activated_gridmap', 'qso', 'map', 'search', 'activators', 'activatorsmap'], true)
        || ($this->uri->segment(1) == 'awards' && in_array($this->uri->segment(2), ['cq', 'iota', 'dxcc', 'ffma', 'gridmaster', 'wab', 'waja', 'was', 'sota', 'pota', 'rda'], true));
    ?>

    <!-- Maps -->
    <?php if ($load_leaflet) { ?>
        <link rel="stylesheet" type="text/css" href="<?php echo base_url(); ?>assets/js/leaflet/leaflet.css" />
    <?php } ?>

    <link rel="icon" href="<?php echo base_url(); ?>favicon.ico">

    <title><?php if(isset($page_title)) { echo htmlspecialchars((string) $page_title, ENT_QUOTES, 'UTF-8'); } ?> - Cloudlog</title>
  </head>
  <body>
