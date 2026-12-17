<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Integration;

use ErnestDefoe\Anthology\Chapter;
use ErnestDefoe\Anthology\Covers;
use ErnestDefoe\Anthology\Series;
use ErnestDefoe\Estuary\Discussions\VisibleDiscussions;
use ErnestDefoe\Estuary\Feed\Entry;
use ErnestDefoe\Estuary\Source\ClaimsDiscussions;
use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Text;
use Flarum\Discussion\Discussion;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Post\CommentPost;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * New chapters: a discussion filed under an Anthology series, by the time it was added, with the
 * series and its place in it. The chapter's discussion never shows a second time as a plain
 * discussion; turn this source off in the admin to show only new series.
 */
class ChapterSource extends QuerySource implements ClaimsDiscussions
{
    public function __construct(
        private readonly VisibleDiscussions $discussions,
        private readonly Covers $covers,
        private readonly SlugManager $slugs,
        private readonly UrlGenerator $url,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'anthology-chapters';
    }

    public function label(): string
    {
        return $this->translator->trans('ernestdefoe-estuary.lib.sources.anthology_chapters');
    }

    public function icon(): string
    {
        return 'fas fa-bookmark';
    }

    public function color(): ?string
    {
        return '#b05f8a';
    }

    public function available(User $actor): bool
    {
        return $actor->hasPermission('anthology.view');
    }

    /**
     * Every chapter in order; who may see which is keep()'s job, on a window's ids. As one subquery
     * MySQL ran it per row: 15 s at 20,000 discussions.
     *
     * @return Builder<Chapter>
     */
    protected function query(User $actor): Builder
    {
        return Chapter::query();
    }

    /**
     * Both halves must hold: the chapter's discussion is one the feed may show, and its series is one
     * the actor may see.
     *
     * @param list<int> $ids
     * @return array<int, true>
     */
    protected function keep(User $actor, array $ids): array
    {
        $readable = $this->discussions->query($actor)->whereIn('discussions.id', $ids)->pluck('discussions.id')->all();
        if ($readable === []) {
            return [];
        }

        $seriesOf = Chapter::query()->whereIn('anthology_chapters.discussion_id', $readable)->pluck('anthology_chapters.series_id', 'anthology_chapters.discussion_id');
        $visible = [];
        foreach (Series::query()->whereVisibleTo($actor)->whereIn('anthology_series.id', $seriesOf->unique()->values()->all())->pluck('anthology_series.id') as $id) {
            if (is_numeric($id)) {
                $visible[(int) $id] = true;
            }
        }

        $keep = [];
        foreach ($seriesOf as $discussionId => $seriesId) {
            if (is_numeric($seriesId) && isset($visible[(int) $seriesId])) {
                $keep[(int) $discussionId] = true;
            }
        }

        return $keep;
    }

    protected function publishedColumn(): string
    {
        return 'anthology_chapters.created_at';
    }

    public function claimedDiscussionIds(): QueryBuilder
    {
        return Chapter::query()->select('anthology_chapters.discussion_id')->toBase();
    }

    public function present(array $items, User $actor): array
    {
        $chapters = $this->collect($items, Chapter::class);
        $ids = $chapters->keys()->all();
        // Each chapter's number in its series (ties by id, as Anthology reads them), in one query.
        $numbers = Chapter::query()->whereIn('anthology_chapters.discussion_id', $ids)
            ->select('anthology_chapters.discussion_id')
            ->selectSub(function (QueryBuilder $earlier) {
                $earlier->from('anthology_chapters as earlier')->selectRaw('count(*)')
                    ->whereColumn('earlier.series_id', 'anthology_chapters.series_id')
                    ->where(fn (QueryBuilder $q) => $q->whereColumn('earlier.position', '<', 'anthology_chapters.position')
                        ->orWhere(fn (QueryBuilder $q) => $q->whereColumn('earlier.position', 'anthology_chapters.position')
                            ->whereColumn('earlier.discussion_id', '<=', 'anthology_chapters.discussion_id')));
            }, 'number')
            ->toBase()->pluck('number', 'discussion_id');

        $discussions = Discussion::query()->whereIn('discussions.id', $ids)->with('firstPost')->get()->keyBy('id');
        $series = Series::query()->whereIn('anthology_series.id', $chapters->pluck('series_id')->unique()->values()->all())->get()->keyBy('id');

        $type = $this->translator->trans('ernestdefoe-estuary.lib.types.chapter');
        $entries = [];
        foreach ($chapters as $id => $chapter) {
            $discussion = $discussions->get($id);
            $book = $series->get($chapter->series_id);
            if (! $discussion instanceof Discussion || ! $book instanceof Series) {
                continue;
            }
            $first = $discussion->firstPost;

            $entries[$id] = new Entry(
                source: $this->key(),
                id: (int) $id,
                publishedAt: self::stamp($chapter->created_at),
                type: $type,
                title: (string) $discussion->title,
                url: $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion)]),
                userId: $discussion->user_id !== null ? (int) $discussion->user_id : null,
                excerpt: $first instanceof CommentPost && $first->hidden_at === null ? Text::excerpt($first->content) : null,
                imageUrl: $this->covers->url($book),
                context: $this->translator->trans('ernestdefoe-estuary.lib.chapter_of', ['number' => is_numeric($numbers[$id] ?? null) ? (int) $numbers[$id] : 1, 'series' => (string) $book->title]),
            );
        }

        return $entries;
    }
}
