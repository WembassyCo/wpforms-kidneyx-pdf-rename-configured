<?php
/**
 * Plugin Name: WPForms PDF Rename - KidneyX Pattern (Configured)
 * Description: Renames PDF files upon upload in WPForms - Pre-configured for Form ID 88
 * Version: 1.2
 * Author: Wembassy
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// CONFIGURATION - Pre-set for KidneyX Form
define('KIDNEYX_FORM_ID', 88);
define('KIDNEYX_TEAM_FIELD_ID', '2');      // Team Name field
define('KIDNEYX_ABBREV_FIELD_ID', '1');    // Abbreviation field

/**
 * Debug logging - Check WPForms uploads
 */
add_action('wpforms_process_entry_save', 'kidneyx_log_upload', 10, 4);
function kidneyx_log_upload($fields, $entry, $form_id, $form_data) {
    if ($form_id != KIDNEYX_FORM_ID) return;
    
    error_log('KidneyX: Form ' . $form_id . ' submitted');
    error_log('KidneyX: Fields received: ' . print_r(array_keys($fields), true));
    
    foreach ($fields as $field_id => $field) {
        if (isset($field['type']) && $field['type'] === 'file-upload') {
            error_log('KidneyX: File upload field ' . $field_id . ' value: ' . print_r($field['value'], true));
        }
        // Log field 1 and 2 values
        if ($field_id == KIDNEYX_TEAM_FIELD_ID || $field_id == KIDNEYX_ABBREV_FIELD_ID) {
            error_log('KidneyX: Field ' . $field_id . ' (' . $field['label'] . ') = ' . print_r($field['value'], true));
        }
    }
}

/**
 * Method 1: Rename during WPForms entry save
 */
add_action('wpforms_process_entry_save', 'kidneyx_rename_pdf_on_entry_save', 5, 4);

function kidneyx_rename_pdf_on_entry_save($fields, $entry, $form_id, $form_data) {
    // Only process Form ID 88
    if ($form_id != KIDNEYX_FORM_ID) {
        return;
    }
    
    error_log('KidneyX: Processing form ' . $form_id);
    
    $upload_dir = wp_upload_dir();
    
    // Get Team Name and Abbrev from specific field IDs
    $team_name = '';
    $abbrev = '';
    
    // Get from fields array using configured IDs
    if (isset($fields[KIDNEYX_TEAM_FIELD_ID])) {
        $team_value = $fields[KIDNEYX_TEAM_FIELD_ID]['value'];
        $team_name = sanitize_file_name(is_array($team_value) ? implode('_', $team_value) : $team_value);
        error_log('KidneyX: Team name from field ' . KIDNEYX_TEAM_FIELD_ID . ': ' . $team_name);
    }
    
    if (isset($fields[KIDNEYX_ABBREV_FIELD_ID])) {
        $abbrev_value = $fields[KIDNEYX_ABBREV_FIELD_ID]['value'];
        $abbrev = sanitize_file_name(is_array($abbrev_value) ? implode('_', $abbrev_value) : $abbrev_value);
        error_log('KidneyX: Abbrev from field ' . KIDNEYX_ABBREV_FIELD_ID . ': ' . $abbrev);
    }
    
    // Also try from POST data as backup
    if (empty($team_name) && isset($_POST['wpforms']['fields'][KIDNEYX_TEAM_FIELD_ID])) {
        $team_name = sanitize_file_name($_POST['wpforms']['fields'][KIDNEYX_TEAM_FIELD_ID]);
    }
    if (empty($abbrev) && isset($_POST['wpforms']['fields'][KIDNEYX_ABBREV_FIELD_ID])) {
        $abbrev = sanitize_file_name($_POST['wpforms']['fields'][KIDNEYX_ABBREV_FIELD_ID]);
    }
    
    // Process file upload fields
    foreach ($fields as $field_id => $field) {
        if (!isset($field['type']) || $field['type'] !== 'file-upload') {
            continue;
        }
        
        $files = is_array($field['value']) ? $field['value'] : [$field['value']];
        
        if (empty($files)) {
            continue;
        }
        
        foreach ($files as $file_index => $file_url) {
            if (empty($file_url)) {
                continue;
            }
            
            // Check if PDF
            if (strpos(strtolower($file_url), '.pdf') === false) {
                continue;
            }
            
            // Skip if already renamed
            if (strpos($file_url, 'KidneyXEmpower_Submission') !== false) {
                continue;
            }
            
            // Convert URL to path
            $file_path = str_replace($upload_dir['url'], $upload_dir['path'], $file_url);
            
            if (!file_exists($file_path)) {
                error_log('KidneyX: File not found: ' . $file_path);
                continue;
            }
            
            // Build new filename
            if (!empty($team_name) && !empty($abbrev)) {
                $new_filename = $team_name . '_' . $abbrev . '_KidneyXEmpower_Submission.pdf';
            } elseif (!empty($team_name)) {
                $new_filename = $team_name . '_KidneyXEmpower_Submission.pdf';
            } else {
                $original_name = pathinfo($file_path, PATHINFO_FILENAME);
                $new_filename = sanitize_file_name($original_name) . '_KidneyXEmpower_Submission.pdf';
            }
            
            error_log('KidneyX: New filename will be: ' . $new_filename);
            
            // Ensure unique filename
            $new_file_path = $upload_dir['path'] . '/' . $new_filename;
            $counter = 1;
            while (file_exists($new_file_path)) {
                $new_filename = pathinfo($new_filename, PATHINFO_FILENAME) . '_' . $counter . '.pdf';
                $new_file_path = $upload_dir['path'] . '/' . $new_filename;
                $counter++;
            }
            
            // Rename the file
            if (rename($file_path, $new_file_path)) {
                $new_url = $upload_dir['url'] . '/' . $new_filename;
                $fields[$field_id]['value'][$file_index] = $new_url;
                error_log('KidneyX: SUCCESS - Renamed to ' . $new_filename);
            } else {
                error_log('KidneyX: FAILED to rename ' . $file_path);
            }
        }
    }
}

/**
 * Method 2: Process during file upload (earlier hook)
 */
add_filter('wpforms_field_file_upload_process', 'kidneyx_process_file_upload', 10, 2);

function kidneyx_process_file_upload($file_data, $field) {
    // Check if PDF
    if (!isset($file_data['file']) || strpos(strtolower($file_data['file']), '.pdf') === false) {
        return $file_data;
    }
    
    // Skip if already renamed
    if (isset($file_data['filename']) && strpos($file_data['filename'], 'KidneyXEmpower_Submission') !== false) {
        return $file_data;
    }
    
    // Get form data
    $form_data = isset($_POST['wpforms']) ? $_POST['wpforms'] : [];
    $form_id = isset($form_data['id']) ? intval($form_data['id']) : 0;
    
    // Only process Form ID 88
    if ($form_id != KIDNEYX_FORM_ID) {
        return $file_data;
    }
    
    error_log('KidneyX: Processing file upload for form ' . $form_id);
    
    // Get values from POST
    $team_name = '';
    $abbrev = '';
    
    if (isset($form_data['fields'][KIDNEYX_TEAM_FIELD_ID])) {
        $team_name = sanitize_file_name($form_data['fields'][KIDNEYX_TEAM_FIELD_ID]);
    }
    if (isset($form_data['fields'][KIDNEYX_ABBREV_FIELD_ID])) {
        $abbrev = sanitize_file_name($form_data['fields'][KIDNEYX_ABBREV_FIELD_ID]);
    }
    
    error_log('KidneyX: Team=' . $team_name . ', Abbrev=' . $abbrev);
    
    if (empty($team_name)) {
        return $file_data;
    }
    
    // Build filename
    if (!empty($abbrev)) {
        $new_filename = $team_name . '_' . $abbrev . '_KidneyXEmpower_Submission.pdf';
    } else {
        $new_filename = $team_name . '_KidneyXEmpower_Submission.pdf';
    }
    
    $upload_dir = wp_upload_dir();
    $new_file_path = $upload_dir['path'] . '/' . $new_filename;
    
    // Ensure unique
    $counter = 1;
    while (file_exists($new_file_path)) {
        $new_filename = $team_name . '_' . $abbrev . '_KidneyXEmpower_Submission_' . $counter . '.pdf';
        $new_file_path = $upload_dir['path'] . '/' . $new_filename;
        $counter++;
    }
    
    // Rename
    if (isset($file_data['file']) && file_exists($file_data['file'])) {
        if (rename($file_data['file'], $new_file_path)) {
            $file_data['file'] = $new_file_path;
            $file_data['url'] = $upload_dir['url'] . '/' . $new_filename;
            $file_data['filename'] = $new_filename;
            error_log('KidneyX: File renamed to ' . $new_filename);
        } else {
            error_log('KidneyX: Rename failed from ' . $file_data['file'] . ' to ' . $new_file_path);
        }
    }
    
    return $file_data;
}

/**
 * Method 3: After entry is saved (update entry meta)
 */
add_action('wpforms_process_complete', 'kidneyx_rename_after_complete', 10, 4);

function kidneyx_rename_after_complete($fields, $entry, $form_data, $entry_id) {
    if (empty($entry_id)) {
        return;
    }
    
    $form_id = isset($form_data['id']) ? intval($form_data['id']) : 0;
    if ($form_id != KIDNEYX_FORM_ID) {
        return;
    }
    
    error_log('KidneyX: Form ' . $form_id . ' completed, entry ' . $entry_id);
    
    $upload_dir = wp_upload_dir();
    
    // Get values
    $team_name = '';
    $abbrev = '';
    
    if (isset($fields[KIDNEYX_TEAM_FIELD_ID]['value'])) {
        $team_name = sanitize_file_name($fields[KIDNEYX_TEAM_FIELD_ID]['value']);
    }
    if (isset($fields[KIDNEYX_ABBREV_FIELD_ID]['value'])) {
        $abbrev = sanitize_file_name($fields[KIDNEYX_ABBREV_FIELD_ID]['value']);
    }
    
    foreach ($fields as $field_id => $field) {
        if (!isset($field['type']) || $field['type'] !== 'file-upload') {
            continue;
        }
        
        $files = is_array($field['value']) ? $field['value'] : [$field['value']];
        $updated = false;
        
        foreach ($files as $file_index => $file_url) {
            if (empty($file_url) || strpos(strtolower($file_url), '.pdf') === false) {
                continue;
            }
            
            if (strpos($file_url, 'KidneyXEmpower_Submission') !== false) {
                continue;
            }
            
            $file_path = str_replace($upload_dir['url'], $upload_dir['path'], $file_url);
            
            if (!file_exists($file_path)) {
                continue;
            }
            
            if (!empty($team_name) && !empty($abbrev)) {
                $new_filename = $team_name . '_' . $abbrev . '_KidneyXEmpower_Submission.pdf';
            } elseif (!empty($team_name)) {
                $new_filename = $team_name . '_KidneyXEmpower_Submission.pdf';
            } else {
                continue;
            }
            
            $new_file_path = $upload_dir['path'] . '/' . $new_filename;
            $counter = 1;
            while (file_exists($new_file_path)) {
                $new_filename = pathinfo($new_filename, PATHINFO_FILENAME) . '_' . $counter . '.pdf';
                $new_file_path = $upload_dir['path'] . '/' . $new_filename;
                $counter++;
            }
            
            if (rename($file_path, $new_file_path)) {
                $new_url = $upload_dir['url'] . '/' . $new_filename;
                $files[$file_index] = $new_url;
                $updated = true;
                
                // Update entry meta
                if (function_exists('wpforms') && wpforms()->entry) {
                    wpforms()->entry->update_meta($entry_id, $field_id, $new_url);
                }
                
                error_log('KidneyX: Entry updated with new filename: ' . $new_filename);
            }
        }
    }
}

/**
 * Admin notice
 */
add_action('admin_notices', 'kidneyx_admin_notice');
function kidneyx_admin_notice() {
    ?>
    <div class="notice notice-success is-dismissible">
        <p><strong>KidneyX PDF Rename Plugin Active</strong> - Configured for Form ID 88, Field 2 (Team) and Field 1 (Abbrev).</p>
    </div>
    <?php
}
