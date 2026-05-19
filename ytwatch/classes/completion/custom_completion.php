<?php
namespace mod_ytwatch\completion;

use core_completion\activity_custom_completion;

/**
 * Custom completion class for the ytwatch activity.
 */
class custom_completion extends activity_custom_completion {

    /**
     * Fetch the list of custom completion rules that this module defines.
     */
    public static function get_defined_custom_rules(): array {
        return ['completionwatchtime'];
    }

    /**
     * Forcefully guarantee the UI engine knows our rule is active.
     */
    public function get_active_custom_rules(): array {
        return ['completionwatchtime'];
    }

    /**
     * Determines the completion state of a specific custom rule.
     */
    public function get_state(string $rule): int {
        global $DB;

        if ($rule === 'completionwatchtime') {
            $progress = $DB->get_record('ytwatch_progress', [
                'ytwatchid' => $this->cm->instance,
                'userid'     => $this->userid,
            ]);

            // Check our specific iscompleted column
            if ($progress && (int)$progress->iscompleted === 1) {
                return 1; 
            }
        }

        return 0; 
    }

    /**
     * Returns an array of descriptions for all active custom rules.
     */
    public function get_custom_rule_descriptions(): array {
        return [
            'completionwatchtime' => get_string('completionwatchtime', 'mod_ytwatch')
        ];
    }

    /**
     * Returns an array determining the visual display order of the rules.
     * Must include all supported standard rules (like completionview) 
     * and custom rules (like completionwatchtime).
     */
    public function get_sort_order(): array {
        return [
            'completionview',
            'completionwatchtime'
        ];
    }
}