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

namespace mod_externalassignment\local;

use cm_info;
use core\context;

/**
 * Controller for the external assignment
 *
 * @package   mod_externalassignment
 * @copyright 2026 Marcel Suter and Kevin Maurizi
 * @author    2026 Marcel Suter <marcel.suter+ea@bzz.ch>
 * @author    2026 Kevin Maurizi <kevin.maurizi@bzz.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_control {
    /** @var \stdClass the assignment record that contains the global settings for this assign instance */
    private \stdClass $instance;
    /** @var context the context of this cousemodule */
    private context $context;

    /** @var ?cm_info the course module for this assign instance */
    private ?cm_info $coursemodule;

    /** @var \stdClass the course this assign instance belongs to */
    private \stdClass $course;

    /** @var int the course module id */
    private int $coursemoduleid;

    /**
     * Default constructor
     * @param context $coursemodulecontext the context of the course module
     * @param cm_info|null $coursemodule The course module
     * @throws \coding_exception
     */
    public function __construct($coursemodulecontext, ?cm_info $coursemodule) {
        $this->set_context($coursemodulecontext);
        $this->set_coursemodule(cm_info::create($coursemodule));
    }

    /**
     * Add this instance to the database.
     *
     * @param \stdClass $formdata The data submitted from the form
     * @param int $coursemoduleid The course module id
     * @return mixed false if an error occurs or the int id of the new instance
     */
    public function add_instance(\stdClass $formdata, int $coursemoduleid) {
        global $DB;
        $assign = new assign($formdata, $this->get_context());
        if ($this->has_duplicate_name($assign)) {
            $assign->set_externalname('FIXME');
        }

        $returnid = $DB->insert_record('externalassignment', $assign->to_stdclass());
        $this->set_coursemoduleid($coursemoduleid);
        $this->set_instance($DB->get_record('externalassignment', ['id' => $returnid], '*', MUST_EXIST));
        // Cache the course record.
        $this->set_course($DB->get_record('course', ['id' => $formdata->course], '*', MUST_EXIST));
        $this->grade_item_update();
        $this->calendar_event_update();
        return $returnid;
    }

    /**
     * Update this instance in the database.
     *
     * @param \stdClass $formdata - the data submitted from the form
     * @param int $coursemoduleid the id of the course module
     * @return bool false if an error occurs
     * @throws \dml_exception
     */
    public function update_instance(\stdClass $formdata, int $coursemoduleid): bool {
        global $DB;

        // Completion by grade.
        if (isset($formdata->completion) && $formdata->completion == 2) {
            $formdata->needspassinggrade = 1;
        }
        $assign = new assign($formdata, $this->get_context());
        if ($this->has_duplicate_name($assign)) {
            $assign->set_externalname('FIXME');
        }
        $this->set_coursemoduleid($coursemoduleid);
        $data = $assign->to_stdclass();
        $result = $DB->update_record('externalassignment', $data);
        $this->set_instance($DB->get_record('externalassignment', ['id' => $assign->get_id()], '*', MUST_EXIST));
        $this->set_course($DB->get_record('course', ['id' => $formdata->course], '*', MUST_EXIST));
        $this->grade_item_update();
        $this->calendar_event_update();
        return $result;
    }

    /**
     * Delete this instance from the database.
     *
     * @param int $id the id of the external assignment
     * @throws \dml_exception
     */
    public function delete_instance(int $id): void {
        global $DB;
        $this->set_coursemoduleid($id);
        // Delete the shared event as well as any per-student override events (see
        // update_override_calendar_event()) - there can be more than one matching row.
        $events = $DB->get_records(
            'event',
            [
                'modulename' => 'externalassignment',
                'instance' => $this->get_coursemoduleid(),
                'eventtype' => 'due',
            ]
        );
        foreach ($events as $event) {
            \calendar_event::load($event->id)->delete();
        }
        $DB->delete_records('externalassignment_overrides', ['externalassignment' => $id]);
        $DB->delete_records('externalassignment_grades', ['externalassignment' => $id]);
        $DB->delete_records('externalassignment', ['id' => $id]);
    }

    /**
     * checks if there is another assignment with the same external name in the same course
     * @param assign $assign
     */
    private function has_duplicate_name(assign $assign): bool {

        global $DB;
        $count = $DB->count_records_select(
            'externalassignment',
            'externalname = :externalname AND course = :course AND id <> :id',
            [
                'externalname' => $assign->get_externalname(),
                'course' => $assign->get_course(),
                'id' => $assign->get_id(),
            ]
        );
        return $count > 0;
    }
    /**
     * Inserts or updates the grade settings for this assignment in grade_items
     * @return int
     */
    private function grade_item_update(): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $params['itemname'] = $this->get_instance()->name;
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $this->get_instance()->externalgrademax + $this->get_instance()->manualgrademax;
        $params['grademin'] = 0;
        return grade_update(
            'mod/externalassignment',
            $this->get_instance()->course,
            'mod',
            'externalassignment',
            $this->get_instance()->id,
            0,
            null,
            $params
        );
    }

    /**
     * Insert, Update or Delete the calendar event for this assignment
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    private function calendar_event_update(): void {
        self::update_calendar_event($this->get_instance(), $this->get_course()->id, $this->get_coursemoduleid());
    }

    /**
     * Inserts, updates or deletes the "due" calendar event for an externalassignment instance.
     *
     * This is also called from externalassignment_refresh_events() in lib.php, which is Moodle's
     * standard hook for (re-)creating a module's calendar events outside of the settings form -
     * most notably, it is what recreates the event after an activity has been duplicated or a
     * course restored: action-type calendar events are deliberately not included in activity
     * backups (see restore_calendarevents_structure_step), and are instead queued for recreation
     * via the core\task\refresh_mod_calendar_events_task adhoc task at the end of every
     * restore/duplication. See GitHub issue #31.
     *
     * @param \stdClass $instance the externalassignment record
     * @param int $courseid the id of the course the instance belongs to
     * @param int $coursemoduleid the id of the course module
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function update_calendar_event(\stdClass $instance, int $courseid, int $coursemoduleid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $name = $instance->name;
        $event = new \stdClass();
        $event->eventtype = 'due';
        $event->type = CALENDAR_EVENT_TYPE_ACTION;
        $event->name = $name . ' ' . get_string('isdue', 'externalassignment', $name);
        $event->description = format_module_intro(
            'externalassignment',
            $instance,
            $coursemoduleid,
            false
        );
        $event->format = FORMAT_HTML;
        $event->courseid = $courseid;
        $event->groupid = 0;
        $event->userid = 0;
        $event->modulename = 'externalassignment';
        $event->instance = $instance->id;
        $event->timestart = $instance->duedate;
        $event->timesort = $instance->duedate;
        $event->visible = true;
        $event->timeduration = 0;

        $event->id = $DB->get_field(
            'event',
            'id',
            [
                'modulename' => 'externalassignment',
                'instance' => $instance->id,
                'eventtype' => 'due',
                // Distinguishes the shared event from any per-student override events (see
                // update_override_calendar_event()): calendar_event defaults an empty userid to
                // the acting user, so it cannot be relied on to identify the shared event, but
                // courseid=0 is exclusive to the personal override events we create.
                'courseid' => $courseid,
            ]
        );

        // The duedate column is NOT NULL DEFAULT 0, so "no due date" is 0: such an assignment
        // must not have an "is due" event, it would be dated 1 January 1970 and shown as overdue.
        $hasduedate = !empty($instance->duedate);
        // Does the event already exist?
        if ($event->id) {
            $calendarevent = \calendar_event::load($event->id);
            if ($hasduedate) {
                $calendarevent->update($event, false);
            } else {
                // No more due date, so delete the event.
                // Calendar event is no longer needed.
                $calendarevent->delete();
            }
        } else if ($hasduedate) {
            // The event belongs to the activity, so creating it must not depend on the current
            // user's calendar capabilities (e.g. a restore running as another user).
            \calendar_event::create($event, false);
        }
    }

    /**
     * Inserts, updates or deletes the personal "due" calendar event for a student who has an
     * override.
     *
     * The shared event created by update_calendar_event() always uses the assignment's own due
     * date and is visible to every enrolled user, so a student with an extension still had
     * Moodle's Dashboard "Timeline" block and calendar mark their assignment "Overdue" once the
     * *original* due date passed (the overdue flag is computed purely from that shared event's
     * timesort, see calendar/classes/external/event_exporter_base.php). This creates a separate
     * userid-scoped event (courseid=0) with the overridden due date instead, exactly like
     * mod_assign does for its own user/group overrides. See GitHub issue #37.
     *
     * @param \stdClass $instance the externalassignment record
     * @param int $coursemoduleid the id of the course module
     * @param int $userid the id of the student the override belongs to
     * @param int|null $duedate the overridden due date, or null/0 if the override does not
     *                          extend the due date (e.g. only the cutoff date was changed)
     * @return void
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function update_override_calendar_event(
        \stdClass $instance,
        int $coursemoduleid,
        int $userid,
        ?int $duedate
    ): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');

        $eventid = $DB->get_field(
            'event',
            'id',
            [
                'modulename' => 'externalassignment',
                'instance' => $instance->id,
                'eventtype' => 'due',
                'userid' => $userid,
                // Courseid=0 is what marks this as the personal override event, as opposed to
                // the shared event (see update_calendar_event()).
                'courseid' => 0,
            ]
        );

        if (empty($duedate)) {
            // The override does not extend the due date: the student falls back to the shared
            // event, so any personal event left over from a previous override must be removed.
            if ($eventid) {
                \calendar_event::load($eventid)->delete();
            }
            return;
        }

        $name = $instance->name;
        $event = new \stdClass();
        $event->eventtype = 'due';
        $event->type = CALENDAR_EVENT_TYPE_ACTION;
        $event->name = $name . ' ' . get_string('isdue', 'externalassignment', $name);
        $event->description = format_module_intro(
            'externalassignment',
            $instance,
            $coursemoduleid,
            false
        );
        $event->format = FORMAT_HTML;
        // The events API ignores userid-scoped events when courseid is non-zero.
        $event->courseid = 0;
        $event->groupid = 0;
        $event->userid = $userid;
        $event->modulename = 'externalassignment';
        $event->instance = $instance->id;
        $event->timestart = $duedate;
        $event->timesort = $duedate;
        $event->visible = true;
        $event->timeduration = 0;
        $event->priority = CALENDAR_EVENT_USER_OVERRIDE_PRIORITY;

        if ($eventid) {
            $event->id = $eventid;
            \calendar_event::load($eventid)->update($event, false);
        } else {
            \calendar_event::create($event, false);
        }
    }

    /**
     * Gets the instance
     * @return \stdClass
     */
    public function get_instance(): \stdClass {
        return $this->instance;
    }

    /**
     * Sets the instance
     * @param \stdClass $instance
     */
    public function set_instance(\stdClass $instance): void {
        $this->instance = $instance;
    }

    /**
     * Gets the coursemodule
     * @return cm_info|null
     */
    public function get_coursemodule(): ?cm_info {
        return $this->coursemodule;
    }

    /**
     * Sets the coursemodule
     * @param cm_info|null $coursemodule
     */
    public function set_coursemodule(?cm_info $coursemodule): void {
        $this->coursemodule = $coursemodule;
    }

    /**
     * Gets the context
     * @return context
     */
    public function get_context(): context {
        return $this->context;
    }

    /**
     * Sets the context
     * @param context $context
     */
    public function set_context(context $context): void {
        $this->context = $context;
    }



    /**
     * Gets the coursemoduleid
     * @return int
     */
    public function get_coursemoduleid(): int {
        return $this->coursemoduleid;
    }

    /**
     * Sets the coursemoduleid
     * @param int $coursemoduleid
     */
    public function set_coursemoduleid(int $coursemoduleid): void {
        $this->coursemoduleid = $coursemoduleid;
    }


    /**
     * Gets the course
     * @return \stdClass
     */
    public function get_course(): \stdClass {
        return $this->course;
    }

    /**
     * Sets the course
     * @param \stdClass $course
     */
    public function set_course(\stdClass $course): void {
        $this->course = $course;
    }
}
