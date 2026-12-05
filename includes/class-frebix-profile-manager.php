<?php
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Profiles {
    
    private static $instance = null;
    
    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function get_profiles($user_id = null) {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        if (!$user_id) {
            return array();
        }
        
        $profiles = get_user_meta($user_id, '_frebix_measurement_profiles', true);
        return is_array($profiles) ? $profiles : array();
    }
    
    public function get_default_profile($user_id = null) {
        $profiles = $this->get_profiles($user_id);
        
        if (empty($profiles)) {
            return null;
        }
        
        foreach ($profiles as $profile) {
            if (!empty($profile['is_default'])) {
                return $profile;
            }
        }
        
        return $profiles[0];
    }
    
    public function get_profile_by_id($profile_id, $user_id = null) {
        $profiles = $this->get_profiles($user_id);
        
        foreach ($profiles as $profile) {
            if (isset($profile['id']) && (string) $profile['id'] === (string) $profile_id) {
                return $profile;
            }
        }
        
        return null;
    }
    
    public function save_profile($profile_name, $measurements, $unit = '', $user_id = null) {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        if (!$user_id) {
            return false;
        }
        
        $profiles = $this->get_profiles($user_id);
        
        $max = class_exists('Frebix_Measurements') ? Frebix_Measurements::max_profiles() : 5;
        if (count($profiles) >= $max) {
            return false;
        }
        
        if (empty($unit)) {
            $unit = get_option('frebix_measurements_unit', 'cm');
        }
        
        $new_profile = array(
            'id' => 'profile_' . uniqid(),
            'name' => sanitize_text_field($profile_name),
            'is_default' => empty($profiles),
            'measurements' => $measurements,
            'unit' => $unit,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql')
        );
        
        $profiles[] = $new_profile;
        update_user_meta($user_id, '_frebix_measurement_profiles', $profiles);
        
        return $new_profile;
    }
    
    public function update_profile($profile_id, $measurements, $unit = '', $user_id = null, $name = '') {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        if (!$user_id) {
            return false;
        }
        
        $profiles = $this->get_profiles($user_id);
        $updated = false;
        
        foreach ($profiles as $key => $profile) {
            if (isset($profile['id']) && (string) $profile['id'] === (string) $profile_id) {
                $profiles[$key]['measurements'] = $measurements;
                if (!empty($unit)) {
                    $profiles[$key]['unit'] = $unit;
                }
                if ('' !== trim((string) $name)) {
                    $profiles[$key]['name'] = sanitize_text_field($name);
                }
                $profiles[$key]['updated_at'] = current_time('mysql');
                $updated = true;
                break;
            }
        }
        
        if ($updated) {
            update_user_meta($user_id, '_frebix_measurement_profiles', $profiles);
        }
        
        return $updated;
    }
    
    public function delete_profile($profile_id, $user_id = null) {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        if (!$user_id) {
            return false;
        }
        
        $profiles = $this->get_profiles($user_id);
        $found = false;
        
        foreach ($profiles as $key => $profile) {
            if (isset($profile['id']) && (string) $profile['id'] === (string) $profile_id) {
                unset($profiles[$key]);
                $found = true;
                break;
            }
        }
        
        if (!$found) {
            return false;
        }
        
        $profiles = array_values($profiles);
        
        if (!empty($profiles)) {
            $has_default = false;
            foreach ($profiles as $key => $profile) {
                if (!empty($profile['is_default'])) {
                    $has_default = true;
                    break;
                }
            }
            if (!$has_default) {
                $profiles[0]['is_default'] = true;
            }
        }
        
        update_user_meta($user_id, '_frebix_measurement_profiles', $profiles);
        return true;
    }
    
    public function set_default_profile($profile_id, $user_id = null) {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        if (!$user_id) {
            return false;
        }
        
        $profiles = $this->get_profiles($user_id);
        $found = false;
        
        foreach ($profiles as $key => $profile) {
            if (isset($profile['id']) && (string) $profile['id'] === (string) $profile_id) {
                $profiles[$key]['is_default'] = true;
                $found = true;
            } else {
                $profiles[$key]['is_default'] = false;
            }
        }
        
        if (!$found) {
            return false;
        }
        
        update_user_meta($user_id, '_frebix_measurement_profiles', $profiles);
        return true;
    }
}
