<?php

namespace Tests\Unit\EmailBroadcasts;

use App\Models\Church;
use App\Models\Person;
use App\Services\EmailBroadcasts\MergeTags;
use Tests\TestCase;

class MergeTagsTest extends TestCase
{
    public function test_replace_escapes_values_for_html_but_not_for_plain_text(): void
    {
        $variables = ['first_name' => 'Tom & <b>Jerry</b>'];

        $this->assertSame('Hi Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;!', MergeTags::replace('Hi {{ first_name }}!', $variables));
        $this->assertSame('Hi Tom & <b>Jerry</b>!', MergeTags::replace('Hi {{ first_name }}!', $variables, false));
    }

    public function test_defaults_apply_to_blank_or_missing_values_including_escaped_quotes(): void
    {
        $this->assertSame('Hi friend', MergeTags::replace('Hi {{ first_name | default: "friend" }}', ['first_name' => '  ']));
        $this->assertSame('Hi friend', MergeTags::replace('Hi {{first_name|default:"friend"}}', []));
        $this->assertSame('Hi friend', MergeTags::replace('Hi {{ first_name | default: &quot;friend&quot; }}', ['first_name' => null]));
        $this->assertSame('Hi Ann', MergeTags::replace('Hi {{ first_name | default: &quot;friend&quot; }}', ['first_name' => 'Ann']));
        $this->assertSame('Hi Tom &amp; Jerry', MergeTags::replace('Hi {{ first_name | default: "Tom & Jerry" }}', []));
        $this->assertSame('Hi Tom & Jerry', MergeTags::replace('Hi {{ first_name | default: "Tom & Jerry" }}', [], false));
    }

    public function test_blank_values_without_default_become_empty(): void
    {
        $this->assertSame('Hi !', MergeTags::replace('Hi {{ first_name }}!', ['first_name' => '']));
        $this->assertSame('Hi !', MergeTags::replace('Hi {{ first_name }}!', []));
    }

    public function test_tag_names_are_case_insensitive_and_unknown_tags_are_left_alone(): void
    {
        $this->assertSame('Hi Ann {{ favorite_color }}', MergeTags::replace('Hi {{ First_Name }} {{ favorite_color }}', ['first_name' => 'Ann']));
    }

    public function test_unknown_and_used_tags(): void
    {
        $template = '{{ first_name }} {{ FIRST_NAME | default: "x" }} {{ shoe_size }} {{ unsubscribe_url }} {{ shoe_size }} {not a tag} {{ 123 }}';

        $this->assertSame(['shoe_size'], MergeTags::unknownTags($template));
        $this->assertSame(['first_name', 'shoe_size', 'unsubscribe_url'], MergeTags::usedTags($template));
        $this->assertSame([], MergeTags::unknownTags('Plain text'));
    }

    public function test_sample_variables_cover_every_tag_and_prefer_context(): void
    {
        $variables = MergeTags::sampleVariables(['sender_name' => 'Pat Sender', 'unsubscribe_url' => '#']);

        $this->assertSame(array_keys(MergeTags::definitions()), array_keys($variables));
        $this->assertSame('Pat Sender', $variables['sender_name']);
        $this->assertSame('#', $variables['unsubscribe_url']);
        $this->assertSame('Jordan', $variables['first_name']);
    }

    public function test_variables_for_a_person(): void
    {
        $person = new Person(['first_name' => 'Ann', 'last_name' => 'Lee', 'email' => 'ann@example.com']);
        $person->setRelation('homeChurch', new Church(['name' => 'Grace Baptist']));
        $person->setRelation('recruitingProfile', null);

        $variables = MergeTags::variablesFor($person, ['sender_name' => 'Pat', 'unsubscribe_url' => 'https://example.com/u/abc']);

        $this->assertSame(array_keys(MergeTags::definitions()), array_keys($variables));
        $this->assertSame('Ann Lee', $variables['full_name']);
        $this->assertSame('Grace Baptist', $variables['home_church']);
        $this->assertSame('', $variables['recruiter_name']);
        $this->assertSame('Pat', $variables['sender_name']);
        $this->assertSame('', $variables['postal_address']);
        $this->assertSame('https://example.com/u/abc', $variables['unsubscribe_url']);
    }
}
