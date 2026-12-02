<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Emeinitials extends CI_Controller {

    function __construct()
    {
        parent::__construct();

        $this->load->model('user_model');
        if(!$this->user_model->authorize(2)) { $this->session->set_flashdata('notice', 'You\'re not allowed to do that!'); redirect('dashboard'); }
    }

    public function index()
    {
        // Render Page
        $data['page_title'] = "EME Initials";

        $this->load->model('modes');
        $this->load->model('bands');
        $this->load->model('Emeinitials_model');

        $user_id = (int) $this->session->userdata('user_id');

        $data['modes'] = $this->modes->active();
        $data['worked_bands'] = $this->bands->get_worked_bands();
        $data['alias_count'] = count($this->Emeinitials_model->get_aliases($user_id));

        $this->load->view('interface_assets/header', $data);
        $this->load->view('emeinitials/index', $data);
        $this->load->view('interface_assets/footer');
    }

    public function component_eme_results() {
        $this->load->model('Emeinitials_model');

        $band = $this->input->post('band') ?: 'All';
        $mode = $this->input->post('mode') ?: 'All';

        // Get Date format
        if ($this->session->userdata('user_date_format')) {
            $custom_date_format = $this->session->userdata('user_date_format');
        } else {
            $custom_date_format = $this->config->item('qso_date_format');
        }

        $data['timeline_array'] = $this->Emeinitials_model->get_initials($band, $mode);
        $data['custom_date_format'] = $custom_date_format;

        $this->load->view('emeinitials/component_results', $data);
    }

    public function component_aliases() {
        $this->load->model('Emeinitials_model');
        $user_id = (int) $this->session->userdata('user_id');

        $prefill_alias = strtoupper(trim((string) $this->input->get('alias')));
        if (!preg_match('/^[A-Z0-9\/\-]{0,32}$/', $prefill_alias)) {
            $prefill_alias = '';
        }

        $data = [
            'aliases' => $this->Emeinitials_model->get_aliases($user_id),
            'eme_callsigns' => $this->Emeinitials_model->get_eme_callsigns(),
            'prefill_alias' => $prefill_alias,
            'alert_type' => null,
            'alert_message' => null,
            'update_oob_badge' => false,
        ];

        $this->load->view('emeinitials/component_aliases', $data);
    }

    public function add_alias() {
        $this->load->model('Emeinitials_model');
        $user_id = (int) $this->session->userdata('user_id');

        $alias_callsign = (string) $this->input->post('alias_callsign');
        $canonical_callsign = (string) $this->input->post('canonical_callsign');
        $note = (string) $this->input->post('note');

        $result = $this->Emeinitials_model->add_alias($user_id, $alias_callsign, $canonical_callsign, $note);

        if ($result['ok']) {
            $this->output->set_header('HX-Trigger: emeAliasesChanged');
            $alert_type = 'success';
            $alert_message = 'Mapped ' . $result['alias'] . ' to ' . $result['canonical'] . '. EME Initials refreshed.';
            $prefill_alias = '';
            $prefill_canonical = '';
            $prefill_note = '';
        } else {
            $alert_type = 'danger';
            $alert_message = $result['error'];
            $prefill_alias = strtoupper(trim($alias_callsign));
            $prefill_canonical = strtoupper(trim($canonical_callsign));
            $prefill_note = trim($note);
        }

        $data = [
            'aliases' => $this->Emeinitials_model->get_aliases($user_id),
            'eme_callsigns' => $this->Emeinitials_model->get_eme_callsigns(),
            'prefill_alias' => $prefill_alias,
            'prefill_canonical' => $prefill_canonical,
            'prefill_note' => $prefill_note,
            'alert_type' => $alert_type,
            'alert_message' => $alert_message,
            'update_oob_badge' => true,
        ];

        $this->load->view('emeinitials/component_aliases', $data);
    }

    public function delete_alias($id = 0) {
        $this->load->model('Emeinitials_model');
        $user_id = (int) $this->session->userdata('user_id');

        $deleted = $this->Emeinitials_model->delete_alias((int) $id, $user_id);

        if ($deleted) {
            $this->output->set_header('HX-Trigger: emeAliasesChanged');
            $alert_type = 'success';
            $alert_message = 'Callsign alias removed. EME Initials refreshed.';
        } else {
            $alert_type = 'warning';
            $alert_message = 'Callsign alias could not be removed.';
        }

        $data = [
            'aliases' => $this->Emeinitials_model->get_aliases($user_id),
            'eme_callsigns' => $this->Emeinitials_model->get_eme_callsigns(),
            'prefill_alias' => '',
            'alert_type' => $alert_type,
            'alert_message' => $alert_message,
            'update_oob_badge' => true,
        ];

        $this->load->view('emeinitials/component_aliases', $data);
    }
}
