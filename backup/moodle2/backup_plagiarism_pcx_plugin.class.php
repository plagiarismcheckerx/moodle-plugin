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
 * Backup of the per-activity Plagiarism Checker X settings.
 *
 * @package    plagiarism_pcx
 * @copyright  2026 Plagiarism Checker X
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the settings chosen in the activity form (on/off and the checks to run).
 *
 * Check results are not backed up: they belong to the original submissions.
 */
class backup_plagiarism_pcx_plugin extends backup_plagiarism_plugin {
    /**
     * Settings stored in plagiarism_pcx_config for the activity.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $configs = new backup_nested_element('pcx_configs');
        $config = new backup_nested_element('pcx_config', ['id'], ['name', 'value']);
        $wrapper->add_child($configs);
        $configs->add_child($config);

        $config->set_source_table('plagiarism_pcx_config', ['cm' => backup::VAR_MODID]);
        return $plugin;
    }
}
