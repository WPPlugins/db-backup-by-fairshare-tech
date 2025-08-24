<?php
/**
 * Plugin Name: DB Backup by Fairshare.tech
 * Description: Automatically backs up the WordPress database once a week and emails it to the admin.
 * Version: 1.0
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

// Hook into 'plugins_loaded' to initialize the plugin
add_action('plugins_loaded', 'db_backup_by_fairshare_init');

function db_backup_by_fairshare_init()
{
    // Schedule a weekly event if not already scheduled
    if (!wp_next_scheduled('db_backup_by_fairshare_weekly_event')) {
        wp_schedule_event(time(), 'weekly', 'db_backup_by_fairshare_weekly_event');
    }
}

// Hook to the scheduled event to perform the backup
add_action('db_backup_by_fairshare_weekly_event', 'db_backup_by_fairshare_function');

function db_backup_by_fairshare_function()
{
    // Get database credentials from wp-config.php
    $db_name = DB_NAME;
    $db_user = DB_USER;
    $db_password = DB_PASSWORD;
    $db_host = DB_HOST;

    // Define backup file path in uploads/db_backup/
    $uploads_dir = wp_upload_dir();
    $backup_dir = trailingslashit($uploads_dir['basedir']) . 'db_backup/';

    // Create backup directory with permissions
    if (!is_dir($backup_dir)) {
        wp_mkdir_p($backup_dir);
    }

    // Generate unique filename
    $filename = $backup_dir . $db_name . '_' . gmdate('Y-m-d_H-i-s') . '.sql';

    // Find mysqldump path
    $mysqldump_path = 'mysqldump'; // Default to system PATH
    if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        // Windows: Check common paths
        $possible_paths = [
            'C:\xampp\mysql\bin\mysqldump.exe', // XAMPP
            'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe', // Standalone MySQL
        ];
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $mysqldump_path = $path;
                break;
            }
        }
    } else {
        // Linux/Mac: Check common paths
        $possible_paths = [
            '/usr/bin/mysqldump', // Common Linux path
            '/usr/local/bin/mysqldump', // Common alternative
            '/Applications/XAMPP/xamppfiles/bin/mysqldump', // XAMPP on Mac
        ];
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $mysqldump_path = $path;
                break;
            }
        }
    }

    // Escape sensitive data
    $db_user = escapeshellarg($db_user);
    $db_password = escapeshellarg($db_password);
    $db_name = escapeshellarg($db_name);
    $db_host = escapeshellarg($db_host);
    $filename = escapeshellarg($filename);

    // Build mysqldump command
    $command = "$mysqldump_path --opt -h $db_host -u $db_user --password=$db_password $db_name > $filename";

    // Check if exec is available and not disabled
    if (function_exists('exec') && !in_array('exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
        exec($command, $output, $return_var);

        if ($return_var === 0 && file_exists($filename)) {
            // Backup successful, send email
            $to = get_option('admin_email');
            $subject = 'Weekly WordPress Database Backup';
            $message = 'Your weekly database backup has been created by DB Backup by Fairshare.tech. See attachment.';
            $headers = array('Content-Type: text/html; charset=UTF-8');

            // Send email with attachment
            $attachments = array($filename);
            wp_mail($to, $subject, $message, $headers, $attachments);
        }
    }
}

// Deactivation hook to clean up
register_deactivation_hook(__FILE__, 'db_backup_by_fairshare_deactivate');
function db_backup_by_fairshare_deactivate()
{
    wp_clear_scheduled_hook('db_backup_by_fairshare_weekly_event');
}
?>