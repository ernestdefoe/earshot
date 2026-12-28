<?php

namespace ErnestDefoe\Earshot\Tests\integration\forum;

use Carbon\Carbon;
use ErnestDefoe\Earshot\Model\Episode;
use ErnestDefoe\Earshot\Model\Show;
use Flarum\Discussion\Discussion;
use Flarum\Group\Group;
use Flarum\Locale\LocaleManager;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * With Waymark and FoF SEO enabled, the breadcrumbs search engines read name an
 * episode's podcast, as the trail on the page does. Discussions: 1 a tagged
 * episode, 2 an episode with no tag, 3 no episode.
 */
class BreadcrumbsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        // Earshot before Waymark: the order a forum has when it enabled Earshot first.
        $this->extension('ernestdefoe-earshot', 'flarum-tags', 'fof-seo', 'ernestdefoe-waymark');

        $now = Carbon::now();
        $discussion = fn (int $id, string $title, string $slug) => ['id' => $id, 'title' => $title, 'slug' => $slug, 'user_id' => 2, 'first_post_id' => $id, 'comment_count' => 1, 'created_at' => $now];

        $this->prepareDatabase([
            User::class => [['joined_at' => $now] + $this->normalUser()],
            Tag::class => [['id' => 1, 'name' => 'Audio', 'slug' => 'audio', 'position' => 0, 'parent_id' => null]],
            Discussion::class => [$discussion(1, 'First light', 'first-light'), $discussion(2, 'Second wind', 'second-wind'), $discussion(3, 'Not an episode', 'not-an-episode')],
            Post::class => array_map(fn (int $id) => ['id' => $id, 'discussion_id' => $id, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>One</p></t>', 'created_at' => $now], [1, 2, 3]),
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1], ['discussion_id' => 3, 'tag_id' => 1]],
            Show::class => [['id' => 1, 'slug' => 'late-shift', 'title' => 'Late Shift', 'user_id' => 1, 'language' => 'en', 'created_at' => $now]],
            Episode::class => array_map(fn (int $id) => ['id' => $id, 'show_id' => 1, 'discussion_id' => $id, 'guid' => "g$id", 'title' => "Episode $id", 'audio_url' => 'https://cdn.example.com/1.mp3', 'published_at' => $now], [1, 2]),
        ]);
    }

    /** @return list<array{0: string, 1: ?string}> name and URL of each crumb in the page's one breadcrumb list */
    private function trail(string $path): array
    {
        // Extensions are enabled here without their onEnable() step, so the
        // cached catalogue lacks their strings.
        $locales = $this->app()->getContainer()->make(LocaleManager::class);
        $locales->addTranslations('en', __DIR__.'/../../../vendor/flarum/tags/locale/en.yml');
        $locales->addTranslations('en', __DIR__.'/../../../vendor/ernestdefoe/waymark/locale/en.yml');
        $locales->clearCache();

        $response = $this->send($this->request('GET', $path));
        $this->assertSame(200, $response->getStatusCode(), $path);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', (string) $response->getBody(), $blocks);

        $lists = [];
        foreach ($blocks[1] as $json) {
            $data = json_decode($json, true);
            foreach ($data['@graph'] ?? [$data] as $node) {
                if (($node['@type'] ?? null) === 'BreadcrumbList') {
                    $lists[] = $node;
                }
            }
        }
        $this->assertCount(1, $lists);

        return array_map(fn ($item) => [$item['name'], $item['item']['url'] ?? null], $lists[0]['itemListElement']);
    }

    #[Test]
    public function an_episode_names_its_podcast_between_its_tag_and_itself(): void
    {
        $this->assertSame([
            ['Home', 'http://localhost/'],
            ['Audio', 'http://localhost/t/audio'],
            ['Late Shift', 'http://localhost/podcasts/late-shift'],
            ['First light', null],
        ], $this->trail('/d/1-first-light'));
    }

    #[Test]
    public function the_podcast_is_not_taken_for_a_tag(): void
    {
        // "Tags on every trail" adds the tags page above a discussion's tag; an untagged episode has none.
        $this->setting('ernestdefoe-waymark.tags_crumb', 'always');

        $this->assertSame([
            ['Home', 'http://localhost/'],
            ['Late Shift', 'http://localhost/podcasts/late-shift'],
            ['Second wind', null],
        ], $this->trail('/d/2-second-wind'));
    }

    #[Test]
    public function other_discussions_keep_their_trail(): void
    {
        $this->assertSame(['Home', 'Audio', 'Not an episode'], array_column($this->trail('/d/3-not-an-episode'), 0));
    }

    #[Test]
    public function a_visitor_who_may_not_see_podcasts_is_not_told_of_one(): void
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', 'earshot.view')->where('group_id', Group::GUEST_ID)->delete();

        $this->assertSame(['Home', 'Audio', 'First light'], array_column($this->trail('/d/1-first-light'), 0));
    }
}
