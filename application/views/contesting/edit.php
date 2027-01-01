
<div class="container">

	<br>
	<?php if($this->session->flashdata('message')) { ?>
		<!-- Display Message -->
		<div class="alert-message error">
			<p><?php echo $this->session->flashdata('message'); ?></p>
		</div>
	<?php } ?>

	<div class="card">
		<div class="card-header">
			<?php echo $page_title; ?>
		</div>
		<div class="card-body">
			<h5 class="card-title"></h5>
			<p class="card-text"></p>
			<?php if($this->session->flashdata('notice')) { ?>
				<div id="message" >
					<?php echo $this->session->flashdata('notice'); ?>
				</div>
			<?php } ?>

			<?php $this->load->helper('form'); ?>

			<?php echo validation_errors(); ?>

			<form method="post" action="<?php echo site_url('contesting/edit/'); ?><?php echo $contest->id; ?>" name="edit_contest">
				<div class="mb-3">
					<label for="contestnameInput"><?php echo lang('contesting_contest_name'); ?></label>
					<input type="text" class="form-control" name="name" id="nameInput" aria-describedby="contestnameInputHelp" value="<?php if(set_value('name') != "") { echo htmlspecialchars(set_value('name'), ENT_QUOTES, 'UTF-8'); } else { echo htmlspecialchars($contest->name, ENT_QUOTES, 'UTF-8'); } ?>" required>
					<small id="contestnameInputHelp" class="form-text text-muted"><?php echo lang('admin_contest_name_of_contest'); ?></small>
				</div>

				<div class="mb-3">
					<label for="adifnameInput"><?php echo lang('admin_contest_name_adif'); ?></label>
					<input type="text" class="form-control" name="adifname" id="adifnameInput" aria-describedby="adifnameInputHelp" value="<?php if(set_value('adifname') != "") { echo htmlspecialchars(set_value('adifname'), ENT_QUOTES, 'UTF-8'); } else { echo htmlspecialchars($contest->adifname, ENT_QUOTES, 'UTF-8'); } ?>">
					<small id="adifnameInputHelp" class="form-text text-muted"><?php echo lang('admin_contest_name_of_adif'); ?></small>
				</div>

				<div class="mb-3">
					<label for="activeInput"><?php echo lang('admin_contest_menu_active'); ?></label>
					<select id="activeInput" class="form-select mode form-select-sm" name="active">
        				<option value="1" <?php echo $contest->active == 1 ? "selected=\"selected\"" : ""; ?>>
            				<?php echo lang('admin_contest_menu_active'); ?>
        				</option>
        				<option value="0" <?php echo $contest->active == 0 ? "selected=\"selected\"" : ""; ?>>
            				<?php echo lang('admin_contest_menu_n_active'); ?>
        				</option>
    				</select>
					<small id="activeInputHelp" class="form-text text-muted"><?php echo lang('admin_contest_edit_active_hint'); ?></small>
				</div>

				<button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-plus-square"></i> <?php echo lang('admin_save'); ?></button>

			</form>
		</div>
	</div>

	<br>

</div>
