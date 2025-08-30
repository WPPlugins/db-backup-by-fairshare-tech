<?php
/**
 * Plugin Name: DB Backup by Fairshare.tech
 * Description: Automatically backs up the WordPress database at a user-defined frequency and optionally emails it to the admin. Uses mysqldump if available, otherwise falls back to PHP-based backup. Provides a custom endpoint for real cron jobs.
 * Version: 1.0.1
 * Author: Fair Share IT Services PVT. LTD.
 * Author URI: https://fairshare.tech
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: db-backup-by-fairshare-tech
 */

// Prevent direct access to this file
if (!defined('ABSPATH')) {
    exit;
}

// Add settings page
add_action('admin_menu', 'db_backup_by_fairshare_add_settings_page');
function db_backup_by_fairshare_add_settings_page() {
    add_options_page(
        'DB Backup Settings',
        'DB Backup',
        'manage_options',
        'db_backup_settings',
        'db_backup_by_fairshare_settings_page'
    );
}

// Register settings
add_action('admin_init', 'db_backup_by_fairshare_register_settings');
function db_backup_by_fairshare_register_settings() {
    register_setting('db_backup_settings_group', 'db_backup_frequency', [
        'sanitize_callback' => 'sanitize_text_field',
        'default' => 'weekly'
    ]);
    register_setting('db_backup_settings_group', 'db_backup_send_email', [
        'sanitize_callback' => 'sanitize_text_field',
        'default' => 'no'
    ]);
    register_setting('db_backup_settings_group', 'db_backup_key', [
        'sanitize_callback' => 'sanitize_text_field'
    ]);
    register_setting('db_backup_settings_group', 'db_backup_nonce', [
        'sanitize_callback' => 'sanitize_text_field'
    ]);
    register_setting('db_backup_settings_group', 'db_backup_last_timestamp', [
        'sanitize_callback' => 'absint',
        'default' => 0
    ]);
}

// Settings page
function db_backup_by_fairshare_settings_page() {
    $key = get_option('db_backup_key');
    $nonce = get_option('db_backup_nonce');
    if (empty($key)) {
        $key = wp_generate_password(32, false);
        update_option('db_backup_key', $key);
    }
    if (empty($nonce)) {
        $nonce = wp_create_nonce('db_backup_trigger');
        update_option('db_backup_nonce', $nonce);
    }

    $url = home_url('/?db_backup_trigger=1&key=' . esc_attr($key) . '&nonce=' . esc_attr($nonce));
    $frequency = get_option('db_backup_frequency', 'weekly');
    $send_email = get_option('db_backup_send_email', 'no');
    $last_backup_timestamp = get_option('db_backup_last_timestamp', 0);

    // Calculate next backup time
    $next_backup_time = 'No backups created yet.';
    if ($last_backup_timestamp) {
        $intervals = [
            'daily' => DAY_IN_SECONDS,
            'weekly' => WEEK_IN_SECONDS,
            'monthly' => 30 * DAY_IN_SECONDS
        ];
        $interval = isset($intervals[$frequency]) ? $intervals[$frequency] : WEEK_IN_SECONDS;
        $next_backup_timestamp = $last_backup_timestamp + $interval;
        $next_backup_time = wp_date('F j, Y, g:i A T', $next_backup_timestamp);
    }

    // Format last backup time
    $last_backup_time = $last_backup_timestamp ? wp_date('F j, Y, g:i A T', $last_backup_timestamp) : 'No backups created yet.';

    // Cron syntax based on frequency
    $cron_syntax = [
        'daily' => '0 0 * * *',
        'weekly' => '0 0 * * 0',
        'monthly' => '0 0 1 * *'
    ];
    $cron_schedule = isset($cron_syntax[$frequency]) ? $cron_syntax[$frequency] : $cron_syntax['weekly'];
    $cron_description = [
        'daily' => 'every day at midnight',
        'weekly' => 'every Sunday at midnight',
        'monthly' => 'the first of every month at midnight'
    ];
    $cron_desc = isset($cron_description[$frequency]) ? $cron_description[$frequency] : $cron_description['weekly'];

    ?>
    <div class="wrap">
        <style>
            .db-backup-settings {
                max-width: 800px;
                margin: 20px auto;
                background: #fff;
                padding: 20px;
                border-radius: 8px;
                box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            }
            .db-backup-settings h1 {
                color: #23282d;
                font-size: 24px;
                margin-bottom: 20px;
            }
            .db-backup-settings h2 {
                color: #23282d;
                font-size: 18px;
                margin-top: 20px;
                margin-bottom: 10px;
            }
            .db-backup-settings p {
                color: #444;
                line-height: 1.6;
            }
            .db-backup-settings code {
                background: #f4f4f4;
                padding: 2px 6px;
                border-radius: 4px;
                font-size: 14px;
            }
            .db-backup-form {
                display: grid;
                gap: 20px;
                margin-bottom: 20px;
            }
            .db-backup-form label {
                font-weight: 600;
                color: #23282d;
                margin-bottom: 5px;
                display: block;
            }
            .db-backup-form select,
            .db-backup-form input[type="radio"] {
                margin-right: 10px;
            }
            .db-backup-form select {
                padding: 8px;
                border: 1px solid #ddd;
                border-radius: 4px;
                width: 200px;
            }
            .db-backup-form .radio-group {
                display: flex;
                gap: 20px;
            }
            .db-backup-form input[type="submit"] {
                background: #2271b1;
                color: #fff;
                padding: 10px 20px;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-size: 14px;
            }
            .db-backup-form input[type="submit"]:hover {
                background: #135e96;
            }
            .db-backup-settings ul {
                list-style: disc;
                margin-left: 20px;
            }
            .backup-status {
                margin-top: 10px;
                padding: 10px;
                border: 1px solid #ddd;
                border-radius: 4px;
                background: #f9f9f9;
            }
            @media (max-width: 600px) {
                .db-backup-settings {
                    padding: 15px;
                }
                .db-backup-form select {
                    width: 100%;
                }
            }
        </style>
        <div class="db-backup-settings">
            <h1>DB Backup by Fairshare.tech Settings</h1>
            <p>Configure your database backup settings below. This plugin uses a real server cron job to trigger backups, ensuring reliability without depending on site traffic. Backups are saved in <code>wp-content/uploads/db_backup/</code>.</p>
            
            <form method="post" action="options.php" class="db-backup-form">
                <?php
                settings_fields('db_backup_settings_group');
                do_settings_sections('db_backup_settings');
                ?>
                <div>
                    <label for="db_backup_frequency">Backup Frequency</label>
                    <select name="db_backup_frequency" id="db_backup_frequency">
                        <option value="daily" <?php selected($frequency, 'daily'); ?>>Daily</option>
                        <option value="weekly" <?php selected($frequency, 'weekly'); ?>>Weekly</option>
                        <option value="monthly" <?php selected($frequency, 'monthly'); ?>>Monthly</option>
                    </select>
                    <p class="description">Choose how often to back up your database. Default is weekly.</p>
                </div>
                <div>
                    <label>Email Backup</label>
                    <div class="radio-group">
                        <label><input type="radio" name="db_backup_send_email" value="yes" <?php checked($send_email, 'yes'); ?>> Yes</label>
                        <label><input type="radio" name="db_backup_send_email" value="no" <?php checked($send_email, 'no'); ?>> No</label>
                    </div>
                    <p class="description">Choose whether to email the backup file to the admin email (<?php echo esc_html(get_option('admin_email')); ?>). Default is No.</p>
                </div>
                <?php submit_button('Save Settings'); ?>
            </form>

            <h2>Backup Status</h2>
            <div class="backup-status">
                <p><strong>Last Backup:</strong> <?php echo esc_html($last_backup_time); ?></p>
                <p><strong>Next Backup:</strong> <?php echo esc_html($next_backup_time); ?></p>
            </div>

            <h2>Setup Cron Job</h2>
            <p>Backups will only run according to the selected frequency (<?php echo esc_html($cron_desc); ?>), even if the cron job is triggered more frequently. For best results, set the cron schedule to <?php echo esc_html($cron_desc); ?>. In cron syntax: <code><?php echo esc_html($cron_schedule); ?></code></p>
            <ol>
                <li>Log into your hosting control panel (e.g., cPanel, Plesk, or your server's cron manager).</li>
                <li>Create a new cron job.</li>
                <li>Set the schedule to <?php echo esc_html($cron_desc); ?>. In cron syntax: <code><?php echo esc_html($cron_schedule); ?></code></li>
                <li>Use one of these commands:</li>
                <ul>
                    <li><strong>wget:</strong> <code>wget -q -O - "<?php echo esc_url($url); ?>" >/dev/null 2>&1</code></li>
                    <li><strong>curl:</strong> <code>curl -s "<?php echo esc_url($url); ?>" >/dev/null 2>&1</code></li>
                </ul>
                <li>Save the cron job.</li>
            </ol>
            <p><strong>Note:</strong> The key and nonce in the URL are unique to your site for security. To regenerate them, deactivate and reactivate the plugin or delete the 'db_backup_key' and 'db_backup_nonce' options from the wp_options table.</p>
            <p>If your host doesn't support cron jobs, consider using an external service like <a href="https://www.easycron.com" target="_blank">EasyCron</a> or <a href="https://www.setcronjob.com" target="_blank">SetCronJob</a>.</p>
        </div>
    </div>
    <?php
}

// Check for cron trigger on init (early priority)
add_action('init', 'db_backup_by_fairshare_check_trigger', 1);
function db_backup_by_fairshare_check_trigger() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below for cron endpoint
    if (isset($_GET['db_backup_trigger']) && isset($_GET['key']) && isset($_GET['nonce'])) {
        $stored_key = get_option('db_backup_key');
        $stored_nonce = get_option('db_backup_nonce');
        $nonce = sanitize_text_field(wp_unslash($_GET['nonce']));
        if ($_GET['key'] !== $stored_key || !wp_verify_nonce($nonce, 'db_backup_trigger')) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('DB Backup by Fairshare.tech: Invalid key or nonce for backup trigger');
            }
            echo 'Invalid key or nonce.';
            exit;
        }

        // Check if backup is due based on frequency
        $frequency = get_option('db_backup_frequency', 'weekly');
        $last_backup_timestamp = get_option('db_backup_last_timestamp', 0);
        $current_time = current_time('timestamp');

        $intervals = [
            'daily' => DAY_IN_SECONDS,
            'weekly' => WEEK_IN_SECONDS,
            'monthly' => 30 * DAY_IN_SECONDS
        ];
        $interval = isset($intervals[$frequency]) ? $intervals[$frequency] : WEEK_IN_SECONDS;

        if ($last_backup_timestamp && ($current_time < $last_backup_timestamp + $interval)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('DB Backup by Fairshare.tech: Backup not due yet. Next backup at ' . wp_date('Y-m-d H:i:s', $last_backup_timestamp + $interval));
            }
            echo 'Backup not due yet.';
            exit;
        }

        if (!ini_get('safe_mode') && function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Needed for large database backups
            set_time_limit(600); // 10 minutes
        }
        ignore_user_abort(true);
        nocache_headers();
        db_backup_by_fairshare_function();
        echo 'Backup triggered successfully.';
        exit;
    }
}

// Backup function
function db_backup_by_fairshare_function() {
    global $wpdb;

    // Define backup file path in uploads/db_backup/
    $uploads_dir = wp_upload_dir();
    $backup_dir = trailingslashit($uploads_dir['basedir']) . 'db_backup/';
    
    // Create backup directory with permissions
    if (!is_dir($backup_dir)) {
        wp_mkdir_p($backup_dir);
    }
    // if (!is_writable($backup_dir)) {
    //     if (defined('WP_DEBUG') && WP_DEBUG) {
    //         // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    //         error_log('DB Backup by Fairshare.tech: Backup directory ' . $backup_dir . ' is not writable');
    //     }
    //     return;
    // }

    // Generate unique filename
    $filename = $backup_dir . DB_NAME . '_' . gmdate('Y-m-d_H-i-s') . '.sql';

    // Try mysqldump first
    $backup_success = db_backup_by_fairshare_mysqldump($filename);

    // If mysqldump fails, fall back to PHP-based backup
    if (!$backup_success) {
        $backup_success = db_backup_by_fairshare_php_backup($filename);
    }

    // If backup was created, update timestamp and check email setting
    if ($backup_success && file_exists($filename)) {
        update_option('db_backup_last_timestamp', current_time('timestamp'));
        $send_email = get_option('db_backup_send_email', 'no');
        if ($send_email === 'yes') {
            $to = get_option('admin_email');
            $subject = 'WordPress Database Backup';
            $message = 'Your database backup has been created by DB Backup by Fairshare.tech. See attachment.';
            $headers = array('Content-Type: text/html; charset=UTF-8');
            $attachments = array($filename);
            
            // Send email
            if (!wp_mail($to, $subject, $message, $headers, $attachments)) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('DB Backup by Fairshare.tech: Failed to send email with backup ' . $filename);
                }
            }
        }
    } else {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('DB Backup by Fairshare.tech: Failed to create backup ' . $filename);
        }
    }
}

// Attempt backup using mysqldump
function db_backup_by_fairshare_mysqldump($filename) {
    if (!function_exists('exec') || in_array('exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('DB Backup by Fairshare.tech: mysqldump not available, falling back to PHP-based backup');
        }
        return false;
    }

    $db_name = DB_NAME;
    $db_user = DB_USER;
    $db_password = DB_PASSWORD;
    $db_host = DB_HOST;

    $mysqldump_path = 'mysqldump';
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        $possible_paths = [
            str_replace('/', '\\', WP_CONTENT_DIR . '\\..\\..\\mysql\\bin\\mysqldump.exe'), // XAMPP relative path
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
        ];
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $mysqldump_path = $path;
                break;
            }
        }
    } else {
        $possible_paths = [
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
            '/Applications/XAMPP/xamppfiles/bin/mysqldump',
        ];
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $mysqldump_path = $path;
                break;
            }
        }
    }

    // Escape only credentials and DB name
    $db_user = escapeshellarg($db_user);
    $db_password = $db_password ? escapeshellarg($db_password) : '';
    $db_name = escapeshellarg($db_name);
    $db_host = escapeshellarg($db_host);

    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Use backslashes and cmd.exe for Windows
        $filename = str_replace('/', '\\', $filename);
        $command = '"' . $mysqldump_path . '" --opt -h ' . $db_host . ' -u ' . $db_user;
        if ($db_password) {
            $command .= ' --password=' . $db_password;
        }
        $command .= ' ' . $db_name . ' > "' . $filename . '" 2>&1';
    } else {
        $filename = escapeshellarg($filename);
        $command = "$mysqldump_path --opt -h $db_host -u $db_user";
        if ($db_password) {
            $command .= " --password=$db_password";
        }
        $command .= " $db_name > $filename 2>&1";
    }

    exec($command, $output, $return_var);

    if ($return_var === 0 && file_exists($filename)) {
        return true;
    }

    if (defined('WP_DEBUG') && WP_DEBUG) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log('DB Backup by Fairshare.tech: mysqldump failed. Command: ' . $command . ', Return code: ' . $return_var . ', Output: ' . ($output ? implode(', ', $output) : 'No output'));
    }
    return false;
}

// PHP-based backup using $wpdb
function db_backup_by_fairshare_php_backup($filename) {
    global $wpdb;

    // Initialize SQL output
    $sql = "-- WordPress Database Backup by Fairshare.tech\n";
    $sql .= "-- Generated: " . gmdate('Y-m-d H:i:s') . "\n";
    $sql .= "-- Database: " . DB_NAME . "\n\n";
    $sql .= "SET NAMES utf8mb4;\n";
    $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

    // Get all tables
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Necessary for full database backup, caching not applicable
    $tables = $wpdb->get_results('SHOW TABLES', ARRAY_N);
    if (empty($tables)) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('DB Backup by Fairshare.tech: No tables found for PHP backup');
        }
        return false;
    }

    foreach ($tables as $table) {
        $table = $table[0];

        // Sanitize table name to prevent injection (though sourced from SHOW TABLES)
        $table = sanitize_text_field($table);

        // Get CREATE TABLE statement
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Necessary for full database backup, read-only query, table name from SHOW TABLES, caching not applicable
        $create = $wpdb->get_row("SHOW CREATE TABLE `$table`", ARRAY_A);
        if (!$create) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('DB Backup by Fairshare.tech: Failed to get CREATE TABLE for ' . $table);
            }
            continue;
        }
        $sql .= "-- Table structure for `$table`\n";
        $sql .= "DROP TABLE IF EXISTS `$table`;\n";
        $sql .= $create['Create Table'] . ";\n\n";

        // Get table data
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Necessary for full database backup, table name from SHOW TABLES, caching not applicable
        $rows = $wpdb->get_results("SELECT * FROM `$table`", ARRAY_A);
        if (!empty($rows)) {
            $sql .= "-- Data for `$table`\n";
            $columns = array_keys($rows[0]);
            $column_list = '`' . implode('`,`', array_map('esc_sql', $columns)) . '`';
            $sql .= "INSERT INTO `$table` ($column_list) VALUES\n";

            $row_count = count($rows);
            foreach ($rows as $i => $row) {
                $values = [];
                foreach ($row as $value) {
                    if (is_null($value)) {
                        $values[] = 'NULL';
                    } else {
                        $values[] = "'" . esc_sql($value) . "'";
                    }
                }
                $sql .= '(' . implode(',', $values) . ')';
                $sql .= ($i < $row_count - 1) ? ",\n" : ";\n\n";
            }
        }
    }

    $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    // Write to file
    $result = file_put_contents($filename, $sql);
    if ($result === false) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('DB Backup by Fairshare.tech: Failed to write PHP backup to ' . $filename);
        }
        return false;
    }

    return true;
}

// Generate key and defaults on activation
register_activation_hook(__FILE__, 'db_backup_by_fairshare_activate');
function db_backup_by_fairshare_activate() {
    if (!get_option('db_backup_key')) {
        update_option('db_backup_key', wp_generate_password(32, false));
    }
    if (!get_option('db_backup_nonce')) {
        update_option('db_backup_nonce', wp_create_nonce('db_backup_trigger'));
    }
    if (!get_option('db_backup_frequency')) {
        update_option('db_backup_frequency', 'weekly');
    }
    if (!get_option('db_backup_send_email')) {
        update_option('db_backup_send_email', 'no');
    }
    if (!get_option('db_backup_last_timestamp')) {
        update_option('db_backup_last_timestamp', 0);
    }
}

// No deactivation cleanup needed since no WP-Cron scheduling
?>