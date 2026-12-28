<?php

namespace ErnestDefoe\Earshot;

use ErnestDefoe\Earshot\Model\Episode;
use Flarum\Http\RequestUtil;
use Flarum\Http\UrlGenerator;
use FoF\Seo\Breadcrumb\Crumb;
use FoF\Seo\Event\PreparingPageMeta;

/**
 * The breadcrumbs FoF SEO gives search engines name an episode's podcast, just
 * before the episode, as the trail Waymark shows on the page does (the last
 * initializer in js/src/forum/index.js).
 *
 * 🚨 On PreparingPageMeta, not FoF SEO's BuildingBreadcrumb: Waymark reshapes
 * the trail on that one, and counts its crumbs to tell whether the discussion
 * has a tag. This has to come after it, and which of the two extensions boots
 * first is not ours to say: the order is stored when one is enabled, and an
 * update does not sort it again.
 */
class NamePodcastInBreadcrumbs
{
    public function __construct(private UrlGenerator $url)
    {
    }

    public function handle(PreparingPageMeta $event): void
    {
        if ($event->request->getAttribute('routeName') !== 'discussion'
            || ! RequestUtil::getActor($event->request)->hasPermission('earshot.view')) {
            return;
        }

        $trail = $event->properties->breadcrumb();
        $crumbs = $trail->all();

        // One crumb or none is a trail FoF SEO does not publish.
        if (count($crumbs) < 2) {
            return;
        }

        $id = (int) ($event->request->getAttribute('routeParameters')['id'] ?? 0);
        $show = Episode::query()->with('show')->where('discussion_id', $id)->first()?->show;

        if ($show) {
            $podcast = new Crumb($show->title, $this->url->to('forum')->route('earshot.show', ['slug' => $show->slug]));
            array_splice($crumbs, -1, 0, [$podcast]);
            $trail->set($crumbs);
        }
    }
}
