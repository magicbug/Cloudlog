<div class="container">
    <h5><?php echo lang('general_word_filtering_on'); ?> <?php echo htmlspecialchars((string) $filter, ENT_QUOTES, 'UTF-8'); ?></h5>

    <?php $this->load->view('view_log/partial/log_ajax') ?>
