<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot.'/course/moodleform_mod.php');

class mod_ytwatch_mod_form extends moodleform_mod {

    public function definition() {
        global $CFG;
        $mform = $this->_form;

        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');

        $this->standard_intro_elements();

        $mform->addElement('header', 'ytwatchsettings', get_string('pluginname', 'mod_ytwatch'));

        // 1. Media Type Selection
        $options = [
            'youtube' => get_string('mediatype_youtube', 'mod_ytwatch'),
            'local' => get_string('mediatype_local', 'mod_ytwatch')
        ];
        $mform->addElement('select', 'mediatype', get_string('mediatype', 'mod_ytwatch'), $options);
        $mform->setDefault('mediatype', 'youtube');

        // 2. YouTube URL (Hides if Local is selected)
        $mform->addElement('text', 'youtubeurl', get_string('youtubeurl', 'mod_ytwatch'), ['size' => '64']);
        $mform->setType('youtubeurl', PARAM_RAW);
        $mform->hideIf('youtubeurl', 'mediatype', 'eq', 'local');

        // 3. Local Video Upload (Hides if YouTube is selected)
        $mform->addElement('filemanager', 'localvideo', get_string('localvideo', 'mod_ytwatch'), null,
            ['subdirs' => 0, 'maxbytes' => $CFG->maxbytes, 'maxfiles' => 1, 'accepted_types' => ['video']]
        );
        $mform->hideIf('localvideo', 'mediatype', 'eq', 'youtube');

        // 4. Required Time (Defaults to 0 for auto-sync)
        $mform->addElement('text', 'requiredtime', get_string('requiredtime', 'mod_ytwatch'), ['size' => '5']);
        $mform->setType('requiredtime', PARAM_INT);
        $mform->setDefault('requiredtime', 0); 
        $mform->addRule('requiredtime', null, 'numeric', null, 'client');
        $mform->addHelpButton('requiredtime', 'requiredtime', 'mod_ytwatch');

        $mform->addElement('text', 'maxattempts', get_string('maxattempts', 'mod_ytwatch'), ['size' => '5']);
        $mform->setType('maxattempts', PARAM_INT);
        $mform->setDefault('maxattempts', 0);
        $mform->addRule('maxattempts', null, 'numeric', null, 'client');
        $mform->addHelpButton('maxattempts', 'maxattempts', 'mod_ytwatch');

        // Inject Moodle's standard grading settings (Type, Max Grade, Category)
        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Add our custom completion rule to the standard completion dropdown.
     */
    public function add_completion_rules() {
        $mform = $this->_form;

        $mform->addElement('checkbox', 'completionwatchtime', '', get_string('completionwatchtime', 'mod_ytwatch'));
        return ['completionwatchtime'];
    }

    public function completion_rule_enabled($data) {
        return !empty($data['completionwatchtime']);
    }
}