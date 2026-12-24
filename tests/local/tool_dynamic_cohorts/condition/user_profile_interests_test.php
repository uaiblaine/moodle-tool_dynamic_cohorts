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

namespace tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition;

use context_user;
use core_tag_tag;
use tool_dynamic_cohorts\condition_base;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for user_profile_interests condition class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2025 Catalyst IT Australia Pty Ltd
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile_interests::class)]
final class user_profile_interests_test extends \advanced_testcase {
    /**
     * Set up the test case.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Get condition instance for testing.
     *
     * @param array $configdata Config data to be set.
     * @return condition_base
     */
    protected function get_condition(array $configdata = []): condition_base {
        $condition = condition_base::get_instance(0, (object) [
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile_interests',
        ]);
        $condition->set_config_data($configdata);

        return $condition;
    }

    /**
     * Create some user interest tags for testing.
     *
     * @return array List of tags indexed by tag rawname.
     */
    protected function create_tags(): array {
        $user = $this->getDataGenerator()->create_user();

        core_tag_tag::set_item_tags(
            'core',
            'user',
            $user->id,
            context_user::instance($user->id),
            [
                'Cats',
                'Dogs',
                'Horses',
            ]
        );

        $tags = core_tag_tag::get_item_tags('core', 'user', $user->id);
        $this->assertCount(3, $tags);

        // Index tags by rawname and return.
        return array_column($tags, null, 'rawname');
    }

    /**
     * Test retrieving of config data.
     */
    public function test_retrieving_configdata(): void {
        $tags = $this->create_tags();
        $cats = $tags['Cats']->id;
        $horses = $tags['Horses']->id;

        $formdata = [
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$cats, $horses],
        ];

        $actual = $this->get_condition()::retrieve_config_data((object) $formdata);
        $this->assertEquals($formdata, $actual);
    }

    /**
     * Test setting and getting config data.
     */
    public function test_set_and_get_configdata(): void {
        $tags = $this->create_tags();
        $cats = $tags['Cats']->id;
        $horses = $tags['Horses']->id;

        $configdata = [
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$cats, $horses],
        ];

        $condition = $this->get_condition($configdata);

        $this->assertEquals($configdata, $condition->get_config_data());
    }

    /**
     * Test getting config description.
     */
    public function test_config_description(): void {
        $tags = $this->create_tags();

        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$tags['Dogs']->id],
        ]);
        $this->assertEquals(0, strpos($condition->get_config_description(), 'Users with interests containing the following tags '));
        $this->assertStringContainsString('Dogs', $condition->get_config_description());
        $this->assertStringNotContainsString('Horses', $condition->get_config_description());

        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_DOES_NOT_CONTAIN,
            'tags' => [$tags['Horses']->id],
        ]);
        $this->assertEquals(
            0,
            strpos($condition->get_config_description(), 'Users with interests not containing the following tags ')
        );
        $this->assertStringContainsString('Horses', $condition->get_config_description());
        $this->assertStringNotContainsString('Dogs', $condition->get_config_description());
    }

    /**
     * Test is broken.
     */
    public function test_is_broken(): void {
        $tags = $this->create_tags();
        $cats = $tags['Cats']->id;

        $condition = condition_base::get_instance(0, (object) [
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile_interests',
        ]);
        $this->assertFalse($condition->is_broken());

        // Valid tags and operator.
        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$cats],
        ]);
        $this->assertFalse($condition->is_broken());

        // Valid tags and operator.
        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_DOES_NOT_CONTAIN,
            'tags' => [$cats],
        ]);
        $this->assertFalse($condition->is_broken());

        // Invalid tags.
        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [],
        ]);
        $this->assertTrue($condition->is_broken());

        // Invalid operator.
        $condition = $this->get_condition([
            'tags_operator' => condition_base::TEXT_IS_EMPTY,
            'tags' => [$cats],
        ]);
        $this->assertTrue($condition->is_broken());
    }

    /**
     * Test getting correct SQL.
     */
    public function test_get_sql_data(): void {
        global $DB;

        // Create some tags which also creates a user with those tags.
        $tags = $this->create_tags();
        $cats = $tags['Cats']->id;
        $dogs = $tags['Dogs']->id;
        $horses = $tags['Horses']->id;

        // Create extra users.
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        // Confirm one user has all three tags.
        $configdata = [
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$cats],
        ];
        $condition = $this->get_condition($configdata)->get_sql();
        $sql = "SELECT u.id FROM {user} u {$condition->get_join()} WHERE {$condition->get_where()}";
        $result = $DB->get_records_sql($sql, $condition->get_params());
        $this->assertCount(1, $result);
        $id = reset($result)->id;

        $configdata['tags'] = [$dogs];
        $condition = $this->get_condition($configdata)->get_sql();
        $sql = "SELECT u.id FROM {user} u {$condition->get_join()} WHERE {$condition->get_where()}";
        $result = $DB->get_records_sql($sql, $condition->get_params());
        $this->assertCount(1, $result);
        $this->assertSame($id, reset($result)->id);

        $configdata['tags'] = [$horses];
        $condition = $this->get_condition($configdata)->get_sql();
        $sql = "SELECT u.id FROM {user} u {$condition->get_join()} WHERE {$condition->get_where()}";
        $result = $DB->get_records_sql($sql, $condition->get_params());
        $this->assertCount(1, $result);
        $this->assertSame($id, reset($result)->id);

        // Confirm the user is not in the result set when using the TEXT_DOES_NOT_CONTAIN operator.
        $configdata = [
            'tags_operator' => condition_base::TEXT_DOES_NOT_CONTAIN,
            'tags' => [$cats, $dogs, $horses],
        ];
        $condition = $this->get_condition($configdata)->get_sql();
        $sql = "SELECT u.id FROM {user} u {$condition->get_join()} WHERE {$condition->get_where()}";
        $result = $DB->get_records_sql($sql, $condition->get_params());
        $this->assertGreaterThanOrEqual(2, count($result));
        $this->assertNotContains($id, array_column($result, 'id'));
        $this->assertContains($user1->id, array_column($result, 'id'));
        $this->assertContains($user2->id, array_column($result, 'id'));

        // Add some interest tags to the users.
        core_tag_tag::add_item_tag(
            'core',
            'user',
            $user1->id,
            context_user::instance($user1->id),
            'Cats'
        );
        core_tag_tag::add_item_tag(
            'core',
            'user',
            $user2->id,
            context_user::instance($user2->id),
            'Dogs'
        );

        // Confirm there are three users where each user has at least one of the tags.
        $configdata = [
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => [$cats, $dogs, $horses],
        ];
        $condition = $this->get_condition($configdata)->get_sql();
        $sql = "SELECT DISTINCT u.id FROM {user} u {$condition->get_join()} WHERE {$condition->get_where()}";
        $result = $DB->get_records_sql($sql, $condition->get_params());
        $this->assertCount(3, $result);
        $this->assertContains($id, array_column($result, 'id'));
        $this->assertContains($user1->id, array_column($result, 'id'));
        $this->assertContains($user2->id, array_column($result, 'id'));
    }

    /**
     * Test events that the condition is listening to.
     */
    public function test_get_events(): void {
        $this->assertEquals([
            '\core\event\user_created',
            '\core\event\user_updated',
        ], $this->get_condition()->get_events());
    }

    /**
     * Tag ids must be integers: "5<img>" is refused and breaks a stored condition, which then matches nobody.
     */
    public function test_tags_must_be_integer_ids(): void {
        $id = $this->create_tags()['Cats']->id;
        $good = ['tags_operator' => condition_base::TEXT_DOES_NOT_CONTAIN, 'tags' => [(string) $id]];
        $bad = ['tags_operator' => condition_base::TEXT_DOES_NOT_CONTAIN, 'tags' => [$id . '<img src=x>']];

        $condition = $this->get_condition();
        $this->assertSame([], $condition->config_form_validate($good));
        $this->assertArrayHasKey('tags', $condition->config_form_validate($bad));
        $this->assertFalse($this->get_condition($good)->is_broken());
        $this->assertTrue($this->get_condition($bad)->is_broken());

        // Matching nobody: "does not contain" over no valid tag would be every user.
        $this->assertSame('1=0', $this->get_condition($bad)->get_sql()->get_where());
        $this->assertNotSame('1=0', $this->get_condition($good)->get_sql()->get_where());
    }

    /**
     * A missing or unknown operator is refused on save and breaks a stored condition.
     */
    public function test_tags_operator_is_required(): void {
        $condition = $this->get_condition();
        $id = (int) $this->create_tags()['Cats']->id;

        $this->assertArrayHasKey('tags_operator', $condition->config_form_validate(['tags' => [$id]]));
        $this->assertArrayHasKey('tags_operator', $condition->config_form_validate(['tags' => [$id], 'tags_operator' => '1<b>']));
        $good = ['tags' => [$id], 'tags_operator' => condition_base::TEXT_CONTAINS];
        $this->assertSame([], $condition->config_form_validate($good));

        $this->assertTrue($this->get_condition(['tags' => [$id]])->is_broken());
        $this->assertFalse($this->get_condition(['tags' => [$id], 'tags_operator' => condition_base::TEXT_CONTAINS])->is_broken());

        // Broken, it matches nobody rather than every user without the tag.
        $this->assertSame('1=0', $this->get_condition(['tags' => [$id]])->get_sql()->get_where());
        $this->assertNotSame('1=0', $this->get_condition(['tags' => [$id], 'tags_operator' => condition_base::TEXT_CONTAINS])
            ->get_sql()->get_where());
    }

    /**
     * A condition names at most MAX_TAGS tags.
     */
    public function test_tag_list_is_bounded(): void {
        $ids = range(1, user_profile_interests::MAX_TAGS + 1);
        $condition = $this->get_condition();

        $this->assertArrayHasKey('tags', $condition->config_form_validate(
            ['tags_operator' => condition_base::TEXT_CONTAINS, 'tags' => $ids]
        ));
        // The control: the cap itself.
        $this->assertSame([], $condition->config_form_validate(
            ['tags_operator' => condition_base::TEXT_CONTAINS, 'tags' => array_slice($ids, 0, user_profile_interests::MAX_TAGS)]
        ));
    }

    /**
     * One tag repeated counts once per copy against the cap, and a stored repeat is read once.
     */
    public function test_repeated_tags_are_bounded_and_read_once(): void {
        $this->resetAfterTest();
        $tag = $this->create_tags()['Cats'];
        $config = fn(int $copies) => [
            'tags_operator' => condition_base::TEXT_CONTAINS,
            'tags' => array_fill(0, $copies, (string) $tag->id),
        ];

        // The stored config is the posted one: the copies themselves are what the cap bounds.
        $condition = $this->get_condition();
        $this->assertArrayHasKey('tags', $condition->config_form_validate($config(user_profile_interests::MAX_TAGS + 1)));
        $this->assertSame([], $condition->config_form_validate($config(user_profile_interests::MAX_TAGS)));

        // A row stored before the cap (or written by hand) names its tag once and binds it once.
        $stored = $this->get_condition($config(3));
        $this->assertSame(1, substr_count($stored->get_config_description(), 'Cats'));
        $this->assertCount(1, array_filter($stored->get_sql()->get_params(), fn($value) => (int) $value === (int) $tag->id));
    }

    /**
     * A tag deleted after the save is shown by its id, escaped like every badge.
     */
    public function test_missing_tag_description(): void {
        $description = $this->get_condition(['tags_operator' => condition_base::TEXT_CONTAINS, 'tags' => [999999]])
            ->get_config_description();
        $this->assertStringContainsString(get_string('missingtag', 'tool_dynamic_cohorts', 999999), $description);
    }

    /**
     * A tag deleted, or merged into another, breaks the condition: the rule keeps its cohort as it was.
     */
    public function test_a_deleted_or_merged_tag_breaks_the_condition(): void {
        global $DB;

        foreach ([condition_base::TEXT_CONTAINS, condition_base::TEXT_DOES_NOT_CONTAIN] as $operator) {
            foreach (['delete', 'merge'] as $how) {
                $tags = $this->create_tags();
                $cats = $tags['Cats'];
                $config = ['tags_operator' => $operator, 'tags' => [(string) $cats->id, (string) $tags['Horses']->id]];
                $member = $this->getDataGenerator()->create_user();
                $cohort = $this->getDataGenerator()->create_cohort();
                cohort_add_member($cohort->id, $member->id);
                $rule = new \tool_dynamic_cohorts\rule(0, (object) ['name' => 'R', 'enabled' => 1, 'cohortid' => $cohort->id]);
                $rule->save();
                $record = $this->get_condition($config)->get_record();
                $record->set('ruleid', $rule->get('id'));
                $record->set('sortorder', 0);
                $record->save();
                $this->assertFalse($this->get_condition($config)->is_broken());

                if ($how === 'delete') {
                    core_tag_tag::delete_tags([$cats->id]);
                } else {
                    core_tag_tag::get($tags['Dogs']->id, '*')->combine_tags([core_tag_tag::get($cats->id, '*')]);
                }

                $condition = $this->get_condition($config);
                $this->assertTrue($condition->is_broken());
                $this->assertSame(
                    get_string('missingtag', 'tool_dynamic_cohorts', $cats->id),
                    $condition->get_broken_description()
                );
                \tool_dynamic_cohorts\rule_manager::process_rule($rule);
                $this->assertEquals(
                    [$member->id],
                    array_values($DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $cohort->id]))
                );
                $this->assertTrue(\tool_dynamic_cohorts\rule::get_record(['id' => $rule->get('id')])->is_broken());
            }
        }
    }

    /**
     * A tag nobody carries any more is still there, so the condition stays whole.
     */
    public function test_an_unused_tag_does_not_break_the_condition(): void {
        global $DB;

        $cats = $this->create_tags()['Cats'];
        $DB->delete_records('tag_instance', ['tagid' => $cats->id]);
        $condition = $this->get_condition(['tags_operator' => condition_base::TEXT_CONTAINS, 'tags' => [$cats->id]]);
        $this->assertFalse($condition->is_broken());
    }
}
