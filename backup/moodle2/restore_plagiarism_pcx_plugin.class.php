<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Restore of the per-activity Plagiarism Checker X settings.
 *
 * @package    plagiarism_pcx
 * @copyright  2026 Plagiarism Checker X
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the settings chosen in the activity form onto the restored activity.
 */
class restore_plagiarism_pcx_plugin extends restore_plagiarism_plugin {
    /**
     * Paths to process for an activity.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('pcx_config', $this->get_pathfor('/pcx_configs/pcx_config'))];
    }

    /**
     * Store one setting for the restored activity.
     *
     * @param array|stdClass $data
     */
    public function process_pcx_config($data) {
        global $DB;
        $data = (object) $data;
        $cmid = $this->task->get_moduleid();
        if ($DB->record_exists('plagiarism_pcx_config', ['cm' => $cmid, 'name' => $data->name])) {
            return;
        }
        $DB->insert_record('plagiarism_pcx_config', (object) [
            'cm' => $cmid,
            'name' => $data->name,
            'value' => $data->value,
        ]);
    }
}
