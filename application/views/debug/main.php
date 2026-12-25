<div class="container debug_main awards-page">

<div class="card awards-topbar mb-3">
    <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="awards-brand-icon d-inline-flex align-items-center justify-content-center">
                <i class="fas fa-bug"></i>
            </span>
            <div>
                <h1 class="h5 mb-0 fw-semibold"><?php echo $page_title; ?></h1>
                <div class="small text-muted">Copy a Markdown report to paste into a GitHub issue or when asking for help</div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary" id="copyDebugMarkdown">
                <i class="fas fa-copy me-1"></i>Copy as Markdown
            </button>
        </div>
    </div>
</div>

<div class="row">
    <div class="col">

        <div class="card">
            <div class="card-header">Cloudlog Information</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>Version</td>
                        <td><?php echo $this->optionslib->get_option('version')."\n"; ?></td>
                    </tr>
                    <tr>
                        <td>Language</td>
                        <td><?php echo ucfirst($this->config->item('language'))."\n"; ?></td>
                    </tr>
                    <tr>
                        <td>Base URL</td>
                        <td><span id="baseUrl"><a href="<?php echo $this->config->item('base_url')?>" target="_blank"><?php echo $this->config->item('base_url'); ?></a></span> <span data-bs-toggle="tooltip" title="<?php echo lang('copy_to_clipboard'); ?>" onclick='copyURL("<?php echo $this->config->item('base_url'); ?>")'><i class="copy-icon fas fa-copy"></span></td>
                    </tr>
                    <tr>
                        <td>Migration</td>
                        <td><?php echo (isset($migration_version) ? $migration_version : "<span class='badge text-bg-danger'>There is something wrong with your Migration in Database!</span>"); ?></td>
                    </tr>
                    <?php if(file_exists(APPPATH.'config/managed.php')) { ?>
                    <tr>
                        <td>Managed</td>
                        <td><span class="badge text-bg-success">True</span></td>
                    </tr>
                    <?php } ?>
                    <tr>
                        <td>Installation Path</td>
                        <td><?php echo FCPATH; ?></td>
                    </tr>

                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Server Information</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>Server Software</td>
                        <td><?php echo $_SERVER['SERVER_SOFTWARE']; ?></td>
                    </tr>

                    <tr>
                        <td>Server API</td>
                        <td><?php echo php_sapi_name(); ?></td>
                    </tr>

                    <tr>
                        <td>HTTPS</td>
                        <td>
                            <?php if(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') { ?>
                                <span class="badge text-bg-success">Enabled</span>
                            <?php } else { ?>
                                <span class="badge text-bg-warning">Disabled</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>Docker</td>
                        <td>
                            <?php if(isset($is_docker) && $is_docker) { ?>
                                <span class="badge text-bg-success">Detected</span>
                            <?php } else { ?>
                                <span class="badge text-bg-warning">Not Detected</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>PHP Version</td>
                        <td><?php echo phpversion(); ?></td>
                    </tr>

                    <tr>
                        <td>MySQL Version</td>
                        <td><?php echo $this->db->version(); ?></td>
                    </tr>

                    <tr>
                        <td>Available Disk Space</td>
                        <td>
                            <?php 
                            $bytes = disk_free_space(FCPATH);
                            $units = ['B', 'KB', 'MB', 'GB', 'TB'];
                            $power = $bytes > 0 ? floor(log($bytes, 1024)) : 0;
                            echo number_format($bytes / pow(1024, $power), 2) . ' ' . $units[$power];
                            ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Database Information</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>Database Name</td>
                        <td><?php echo $this->db->database; ?></td>
                    </tr>
                    <tr>
                        <td>Table Name</td>
                        <td><?php echo $this->config->item('table_name'); ?></td>
                    </tr>
                    <tr>
                        <td>Character Set</td>
                        <td><?php echo $this->db->char_set; ?></td>
                    </tr>
                    <tr>
                        <td>Collation</td>
                        <td><?php echo $this->db->dbcollat; ?></td>
                    </tr>
                    <?php if (isset($schema_status)) { ?>
                    <tr>
                        <td>Schema Optimization</td>
                        <td>
                            <?php if (empty($schema_status['needs_optimization'])) { ?>
                                <span class="badge text-bg-success">Optimized (InnoDB / utf8mb4)</span>
                            <?php } else { ?>
                                <?php
                                    $pending_parts = array();
                                    if (!empty($schema_status['myisam_tables'])) {
                                        $pending_parts[] = 'MyISAM: ' . implode(', ', $schema_status['myisam_tables']);
                                    }
                                    if (!empty($schema_status['non_utf8mb4_tables'])) {
                                        $pending_parts[] = 'Charset: ' . implode(', ', $schema_status['non_utf8mb4_tables']);
                                    }
                                    if (!empty($schema_status['col_dxcc_needs_int'])) {
                                        $pending_parts[] = 'COL_DXCC type';
                                    }
                                ?>
                                <span class="badge text-bg-warning">Pending</span>
                                <?php if (!empty($pending_parts)) { ?>
                                    <small class="d-block text-muted mt-1"><?php echo htmlspecialchars(implode(' | ', $pending_parts), ENT_QUOTES, 'UTF-8'); ?></small>
                                <?php } ?>
                                <small class="d-block text-muted mt-1">
                                    Run <code>php index.php cron optimize_schema</code> via CLI (or let CLI cron upgrade automatically).
                                </small>
                            <?php } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Codeigniter</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>Version</td>
                        <td><?php echo CI_VERSION; ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Folder Permissions</div>
            <div class="card-body">
                <p>This checks the folders Cloudlog uses are read and writeable by PHP.</p>
                <table width="100%">
                    <tr>
                        <td>/backup</td>
                        <td>
                            <?php if($backup_folder == true) { ?>
                                <span class="badge text-bg-success">Success</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Failed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>/updates</td>
                        <td>
                            <?php if($updates_folder == true) { ?>
                                <span class="badge text-bg-success">Success</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Failed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>/uploads</td>
                        <td>
                            <?php if($uploads_folder == true) { ?>
                                <span class="badge text-bg-success">Success</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Failed</span>
                            <?php } ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card">
            <div class="card-header">PHP Settings</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>memory_limit</td>
                        <td><?php echo ini_get('memory_limit'); ?></td>
                    </tr>
                    <tr>
                        <td>max_execution_time</td>
                        <td><?php echo ini_get('max_execution_time'); ?> seconds</td>
                    </tr>
                    <tr>
                        <td>upload_max_filesize</td>
                        <td><?php echo ini_get('upload_max_filesize'); ?></td>
                    </tr>
                    <tr>
                        <td>post_max_size</td>
                        <td><?php echo ini_get('post_max_size'); ?></td>
                    </tr>
                    <tr>
                        <td>Timezone</td>
                        <td><?php echo ini_get('date.timezone') ?: 'Not set (using system default)'; ?></td>
                    </tr>
                    <tr>
                        <td>allow_url_fopen</td>
                        <td>
                            <?php if(ini_get('allow_url_fopen')) { ?>
                                <span class="badge text-bg-success">Enabled</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Disabled</span>
                            <?php } ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Session Information</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>Session Handler</td>
                        <td><?php echo ini_get('session.save_handler'); ?></td>
                    </tr>
                    <tr>
                        <td>Session Save Path</td>
                        <td><?php echo session_save_path() ?: ini_get('session.save_path'); ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">PHP Modules</div>
            <div class="card-body">
                <table width="100%">
                    <tr>
                        <td>curl</td>
                        <td>
                            <?php if(in_array  ('curl', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>MySQL</td>
                        <td>
                            <?php if(in_array  ('mysqli', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>mbstring</td>
                        <td>
                            <?php if(in_array  ('mbstring', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>xml</td>
                        <td>
                            <?php if(in_array  ('xml', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>openssl</td>
                        <td>
                            <?php if(in_array  ('openssl', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>zip</td>
                        <td>
                            <?php if(in_array  ('zip', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>gd</td>
                        <td>
                            <?php if(in_array  ('gd', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>

                    <tr>
                        <td>json</td>
                        <td>
                            <?php if(in_array  ('json', get_loaded_extensions())) { ?>
                                <span class="badge text-bg-success">Installed</span>
                            <?php } else { ?>
                                <span class="badge text-bg-danger">Not Installed</span>
                            <?php } ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

</div>
