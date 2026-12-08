<?php
if (!defined('BASEPATH')) exit('No direct script access allowed');

class Emeinitials_model extends CI_Model
{
    private $aliases_table = 'eme_callsign_aliases';

    public function aliases_table_exists() {
        return $this->db->table_exists($this->aliases_table);
    }

    public function get_aliases($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !$this->aliases_table_exists()) {
            return [];
        }

        $this->db->from($this->aliases_table);
        $this->db->where('user_id', $user_id);
        $this->db->order_by('canonical_callsign', 'ASC');
        $this->db->order_by('alias_callsign', 'ASC');

        return $this->db->get()->result();
    }

    public function get_alias_map($user_id) {
        $aliases = $this->get_aliases($user_id);
        $map = [];
        foreach ($aliases as $row) {
            $alias = strtoupper(trim((string) $row->alias_callsign));
            $canonical = strtoupper(trim((string) $row->canonical_callsign));
            if ($alias !== '' && $canonical !== '') {
                $map[$alias] = $canonical;
            }
        }
        return $map;
    }

    public function resolve_canonical_callsign($callsign, $alias_map) {
        $current = strtoupper(trim((string) $callsign));
        if ($current === '' || empty($alias_map)) {
            return $current;
        }

        $visited = [];
        $depth = 0;
        while (isset($alias_map[$current]) && !isset($visited[$current]) && $depth < 10) {
            $visited[$current] = true;
            $current = $alias_map[$current];
            $depth++;
        }

        return $current;
    }

    public function add_alias($user_id, $alias_callsign, $canonical_callsign, $note = null) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return ['ok' => false, 'error' => 'Invalid user session.'];
        }

        if (!$this->aliases_table_exists()) {
            return ['ok' => false, 'error' => 'Callsign aliases table is not available. Please run database migrations.'];
        }

        $alias = strtoupper(trim((string) $alias_callsign));
        $canonical = strtoupper(trim((string) $canonical_callsign));
        $note = $note !== null ? trim((string) $note) : null;
        if ($note === '') {
            $note = null;
        } elseif (strlen($note) > 255) {
            $note = substr($note, 0, 255);
        }

        if (!preg_match('/^[A-Z0-9\/\-]{2,32}$/', $alias)) {
            return ['ok' => false, 'error' => 'Alias callsign contains invalid characters or is too short.'];
        }

        if (!preg_match('/^[A-Z0-9\/\-]{2,32}$/', $canonical)) {
            return ['ok' => false, 'error' => 'Primary callsign contains invalid characters or is too short.'];
        }

        if ($alias === $canonical) {
            return ['ok' => false, 'error' => 'Alias callsign and primary callsign cannot be the same.'];
        }

        $map = $this->get_alias_map($user_id);
        if (isset($map[$alias])) {
            return ['ok' => false, 'error' => $alias . ' is already mapped to ' . $map[$alias] . '.'];
        }

        // Prevent circular chains (e.g. A -> B and B -> A, or A -> B -> C -> A)
        $test_map = $map;
        $test_map[$alias] = $canonical;
        $cursor = $canonical;
        $seen = [$alias => true];
        $steps = 0;
        while (isset($test_map[$cursor]) && $steps < 20) {
            if (isset($seen[$cursor])) {
                return ['ok' => false, 'error' => 'Circular alias detected between ' . $alias . ' and ' . $canonical . '.'];
            }
            $seen[$cursor] = true;
            $cursor = $test_map[$cursor];
            $steps++;
        }
        if (isset($seen[$cursor])) {
            return ['ok' => false, 'error' => 'Circular alias detected between ' . $alias . ' and ' . $canonical . '.'];
        }

        $inserted = $this->db->insert($this->aliases_table, [
            'user_id' => $user_id,
            'alias_callsign' => $alias,
            'canonical_callsign' => $canonical,
            'note' => $note,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if (!$inserted) {
            return ['ok' => false, 'error' => 'Failed to save callsign alias.'];
        }

        return ['ok' => true, 'id' => (int) $this->db->insert_id(), 'alias' => $alias, 'canonical' => $canonical];
    }

    public function delete_alias($id, $user_id) {
        $id = (int) $id;
        $user_id = (int) $user_id;
        if ($id <= 0 || $user_id <= 0 || !$this->aliases_table_exists()) {
            return false;
        }

        $this->db->where('id', $id);
        $this->db->where('user_id', $user_id);
        $this->db->delete($this->aliases_table);

        return $this->db->affected_rows() > 0;
    }

    public function get_eme_worked_bands() {
        $CI =& get_instance();
        $CI->load->model('logbooks_model');
        $CI->load->model('bands');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if (!$logbooks_locations_array) {
            return [];
        }

        $escaped_locations = [];
        foreach ($logbooks_locations_array as $location) {
            $escaped_locations[] = $this->db->escape($location);
        }
        $location_list = implode(', ', $escaped_locations);

        $this->db->distinct();
        $this->db->select('LOWER(TRIM(COL_BAND)) as col_band', false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where('station_id in (' . $location_list . ')', null, false);
        $this->db->where('col_prop_mode', 'EME');
        $this->db->where('COL_BAND IS NOT NULL', null, false);
        $this->db->where("TRIM(COL_BAND) != ''", null, false);

        $worked_slots = [];
        foreach ($this->db->get()->result() as $row) {
            if (!empty($row->col_band)) {
                $worked_slots[] = $row->col_band;
            }
        }

        if (empty($worked_slots)) {
            return [];
        }

        // Order worked EME bands according to user's configured band order
        $bandslots = $CI->bands->get_user_bands('None');
        $ordered = [];
        foreach ($bandslots as $slot) {
            if (in_array(strtolower($slot), $worked_slots, true)) {
                $ordered[] = $slot;
            }
        }

        // Include any EME band not present in user's bandslots list
        foreach ($worked_slots as $slot) {
            if (!in_array($slot, array_map('strtolower', $ordered), true)) {
                $ordered[] = $slot;
            }
        }

        return $ordered;
    }

    public function get_eme_worked_modes() {
        $CI =& get_instance();
        $CI->load->model('logbooks_model');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if (!$logbooks_locations_array) {
            return [];
        }

        $escaped_locations = [];
        foreach ($logbooks_locations_array as $location) {
            $escaped_locations[] = $this->db->escape($location);
        }
        $location_list = implode(', ', $escaped_locations);

        $this->db->distinct();
        $this->db->select("COALESCE(NULLIF(TRIM(COL_SUBMODE), ''), TRIM(COL_MODE)) as eme_mode", false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where('station_id in (' . $location_list . ')', null, false);
        $this->db->where('col_prop_mode', 'EME');
        $this->db->order_by('eme_mode', 'ASC');

        $modes = [];
        foreach ($this->db->get()->result() as $row) {
            if (!empty($row->eme_mode)) {
                $modes[] = $row->eme_mode;
            }
        }

        return $modes;
    }

    public function get_eme_callsigns() {
        $CI =& get_instance();
        $CI->load->model('logbooks_model');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if (!$logbooks_locations_array) {
            return [];
        }

        $escaped_locations = [];
        foreach ($logbooks_locations_array as $location) {
            $escaped_locations[] = $this->db->escape($location);
        }
        $location_list = implode(', ', $escaped_locations);

        $this->db->distinct();
        $this->db->select('UPPER(TRIM(COL_CALL)) as callsign', false);
        $this->db->from($this->config->item('table_name'));
        $this->db->where('station_id in (' . $location_list . ')', null, false);
        $this->db->where('col_prop_mode', 'EME');
        $this->db->order_by('callsign', 'ASC');

        $rows = $this->db->get()->result();
        $callsigns = [];
        foreach ($rows as $row) {
            if (!empty($row->callsign)) {
                $callsigns[] = $row->callsign;
            }
        }
        return $callsigns;
    }

    function get_initials($band, $mode) {
        // Input validation
        if (!is_string($band) || !is_string($mode)) {
            log_message('error', 'Invalid input types for band or mode parameters in get_initials');
            return null;
        }

        $CI =& get_instance();
        $CI->load->model('logbooks_model');
        $logbooks_locations_array = $CI->logbooks_model->list_logbook_relationships($this->session->userdata('active_station_logbook'));

        if (!$logbooks_locations_array) {
            return null;
        }

        // Ensure location_list is properly escaped for IN clause
        $escaped_locations = array();
        foreach ($logbooks_locations_array as $location) {
            $escaped_locations[] = $this->db->escape($location);
        }
        $location_list = implode(', ', $escaped_locations);

        $user_id = (int) $this->session->userdata('user_id');
        $result = $this->get_initials_data($band, $mode, $location_list, $user_id);

        return $result;
    }

    public function get_initials_data($band, $mode, $location_list, $user_id = null) {
        // Input validation and sanitization
        if (!is_string($band) || !is_string($mode)) {
            log_message('error', 'Invalid input types for band or mode parameters in get_initials_data');
            return [];
        }
        
        // Sanitize inputs - allow only alphanumeric characters, spaces, and common ham radio characters
        $band = preg_replace('/[^a-zA-Z0-9\s\-]/', '', trim($band));
        $mode = preg_replace('/[^a-zA-Z0-9\s\-]/', '', trim($mode));
        
        // Validate that band and mode are not empty after sanitization (unless they were 'All')
        if (($band !== 'All' && empty($band)) || ($mode !== 'All' && empty($mode))) {
            log_message('error', 'Invalid band or mode parameter after sanitization in get_initials_data');
            return [];
        }

        // Use CodeIgniter's Query Builder for safe parameterized queries
        $this->db->select('COL_PRIMARY_KEY as qso_id, COL_CALL as callsign, date(COL_TIME_ON) as date, upper(COL_GRIDSQUARE) as gridsquare, COL_STATE as state');
        $this->db->from($this->config->item('table_name') . ' thcv');
        $this->db->where('station_id in (' . $location_list . ')', null, false);
        $this->db->where('col_prop_mode', 'EME');

        if ($band != 'All') {
            $this->db->where('col_band', $band);
        }

        if ($mode != 'All') {
            $this->db->group_start();
            $this->db->where('col_mode', $mode);
            $this->db->or_where('col_submode', $mode);
            $this->db->group_end();
        }

        $this->db->order_by('COL_TIME_ON');
        $query = $this->db->get();

        if ($user_id === null) {
            $user_id = (int) $this->session->userdata('user_id');
        }
        $alias_map = $this->get_alias_map($user_id);

        return $this->build_initials_from_rows($query->result(), $alias_map);
    }

    public function build_initials_from_rows($rows, $alias_map = []) {
        // Create a new array after applying alias resolution and rules for initials
        $inits_array = [];

        foreach ($rows as $init) {
            $raw_call = strtoupper(trim((string) $init->callsign));
            $canonical_call = $this->resolve_canonical_callsign($raw_call, $alias_map);

            $resolved = clone $init;
            $resolved->callsign = $canonical_call;

            $calls_array = $this->find_initials($inits_array, $resolved);

            // Is this a new callsign? If so, add it to the initials array
            if (empty($calls_array)) {
                $new_init = new stdClass();
                $new_init->qso_id     = isset($init->qso_id) ? (int) $init->qso_id : 0;
                $new_init->callsign   = $canonical_call;
                $new_init->date       = $init->date;
                $new_init->gridsquare = $init->gridsquare;
                $new_init->state      = $init->state;
                $new_init->count      = 1;
                $new_init->aliases    = ($raw_call !== $canonical_call) ? [$raw_call] : [];
                array_push($inits_array, $new_init);
            }
            else {
                // The callsign isn't unique, now check the location of the entries with the same callsign
                $dup_init = $this->find_duplicate($calls_array, $resolved);

                // Dissimilar locations, we can add this initial to our list, it's new
                if (empty($dup_init)) {
                    $new_init = new stdClass();
                    $new_init->qso_id     = isset($init->qso_id) ? (int) $init->qso_id : 0;
                    $new_init->callsign   = $canonical_call;
                    $new_init->date       = $init->date;
                    $new_init->gridsquare = $init->gridsquare;
                    $new_init->state      = $init->state;
                    $new_init->count      = 1;
                    $new_init->aliases    = ($raw_call !== $canonical_call) ? [$raw_call] : [];
                    array_push($inits_array, $new_init);
                } else {
                    // The location is a duplicate, increment its count by one
                    $dup_init[0]->count++;
                    if ($raw_call !== $canonical_call && !in_array($raw_call, $dup_init[0]->aliases, true)) {
                        $dup_init[0]->aliases[] = $raw_call;
                    }
                }
            }
        }
      
        return $inits_array;
    }

    // Simple test to see if the callsign already appears in the initials array
    private function find_initials($array, $initial) {
        $found_array = [];

        foreach ($array as $data) {
            if ($data->callsign === $initial->callsign) {
                array_push($found_array, $data);
            }
        }
      
        return $found_array;
    }

    // We know that the elements in $array have the same callsign, now check the locator, and state.
    private function find_duplicate($array, $initial) {
        $found_array = [];

        foreach ($array as $data) {
            $found = false;

            if (empty($data->gridsquare) || empty($initial->gridsquare)) {
                // Impossible to do any sort of grid matching, so we mark them as matched
                $found = true;
            }
            else if (strlen($data->gridsquare) == 6 && strlen($initial->gridsquare) == 6) {
                // Are the grids an exact match?
                if (strncmp($data->gridsquare, $initial->gridsquare, 6) == 0) {
                    $found = true;
                }
            }
            else {
                // Are the grids a partial match?
                if (strncmp($data->gridsquare, $initial->gridsquare, 4) == 0) {
                    $found = true;
                }
            }

            if (!empty($data->state) && !empty($initial->state)) {
                // Are the states an exact match?
                if ($data->state === $initial->state) {
                    $found = true;
                }
                else {
                    // Even if the locator matches, a different state means that it's an initial
                    $found = false;
                }
            }

            if ($found) {
                array_push($found_array, $data);
                return $found_array;
            }
        }

        return $found_array;
    }
}
