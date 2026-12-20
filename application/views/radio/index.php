<div class="container awards-page">

	<?php $this->load->view('awards/components/topbar', array(
		'title' => $page_title,
		'subtitle' => 'Monitor connected radios, rotators, and CAT hardware interfaces',
		'icon' => 'fas fa-plug',
		'actions' => array(
			array(
				'label' => 'Radio Commands',
				'url' => site_url('commands'),
				'icon' => 'fas fa-terminal',
				'class' => 'btn-primary',
			),
			array(
				'label' => 'Rotator Commands',
				'url' => site_url('commands#rotator-commands'),
				'icon' => 'fas fa-compass',
				'class' => 'btn-outline-primary',
			),
		),
	)); ?>

	<?php if($this->session->flashdata('message')) { ?>
		<!-- Display Message -->
		<div class="alert alert-info alert-dismissible fade show" role="alert">
			<i class="fas fa-info-circle me-2"></i><?php echo $this->session->flashdata('message'); ?>
			<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
		</div>
	<?php } ?>

	<!-- Active Radios Card -->
	<div class="card">
		<div class="card-header">
			<h5 class="mb-0"><i class="fas fa-signal me-2"></i>Active Radios</h5>
		</div>
		<div class="card-body">
			<p class="card-text"><i class="fas fa-info-circle me-2"></i>Below is a list of active radios that are connected to Cloudlog.</p>
			<p class="card-text"><i class="fas fa-lightbulb me-2"></i>If you haven't connected any radios yet, see the API page to generate API keys.</p>
			
			<div class="table-responsive">
				<!-- Loading indicator -->
				<div id="radio-loading" class="text-center py-4">
					<div class="spinner-border text-primary" role="status">
						<span class="visually-hidden">Loading...</span>
					</div>
					<p class="mt-2 text-muted">Loading radio status...</p>
				</div>
				<!-- Display Radio Statuses -->	  
				<table class="table table-striped status" style="display: none;"></table>
			</div>

			<p class="card-text mt-3">
				<span class="badge text-bg-info"><i class="fas fa-book me-1"></i>Info</span> 
				You can find out how to use the <a href="https://docs.cloudlog.org/guide/radios/" target="_blank">radio functions <i class="fas fa-external-link-alt ms-1"></i></a> in the documentation.
			</p>
		</div>
	</div>

	<div class="card mt-3">
		<div class="card-header">
			<h5 class="mb-0"><i class="fas fa-compass me-2"></i>Active Rotators</h5>
		</div>
		<div class="card-body">
			<p class="card-text"><i class="fas fa-info-circle me-2"></i>Below is a list of rotators reported by Cloudlog Aurora.</p>
			<div class="table-responsive">
				<div id="rotator-loading" class="text-center py-4">
					<div class="spinner-border text-primary" role="status">
						<span class="visually-hidden">Loading...</span>
					</div>
					<p class="mt-2 text-muted">Loading rotator status...</p>
				</div>
				<table class="table table-striped rotator-status" style="display: none;"></table>
			</div>
		</div>
	</div>

</div>
