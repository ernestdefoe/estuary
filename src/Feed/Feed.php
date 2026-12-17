<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Feed;

use ErnestDefoe\Estuary\Source\QuerySource;
use ErnestDefoe\Estuary\Source\Source;
use ErnestDefoe\Estuary\Sources;
use Flarum\User\User;

/**
 * Builds a page: each chosen source returns at most limit + 1 of its newest items after the cursor
 * (one indexed query each), those are merged by (published, source, id) descending and cut to the
 * limit, and only the sources with items on the page present them. Then every author in one query.
 * The cost is the number of sources, never the number of items or the page number.
 */
class Feed
{
    public function __construct(private readonly Sources $sources)
    {
    }

    /**
     * The sources a request may read: the enabled ones the actor could see, narrowed to $types when
     * given, else to the default chips.
     *
     * @param list<string>|null $types
     * @return list<Source>
     */
    public function chosen(User $actor, ?array $types): array
    {
        $chosen = [];
        foreach ($this->sources->arranged() as $row) {
            $source = $row['source'];
            if (! $row['on'] || ! $source->available($actor)) {
                continue;
            }
            if ($types === null ? $row['chip'] : in_array($source->key(), $types, true)) {
                $chosen[] = $source;
            }
        }

        return $chosen;
    }

    public function page(User $actor, FeedQuery $query): Page
    {
        $candidates = [];
        $floor = null;
        foreach ($this->chosen($actor, $query->types) as $source) {
            foreach ($source->fetch($actor, $query->after, $query->limit + 1) as [$at, $id, $item]) {
                $candidates[] = [$at, $source->key(), $id, $item, $source];
            }
            // A source that stopped reading early: nothing below where it stopped is complete yet.
            $stopped = $source instanceof QuerySource ? $source->stoppedAt() : null;
            if ($stopped !== null && ($floor === null || [$stopped[0], $source->key(), $stopped[1]] > $floor)) {
                $floor = [$stopped[0], $source->key(), $stopped[1]];
            }
        }

        usort($candidates, fn (array $a, array $b) => [$b[0], $b[1], $b[2]] <=> [$a[0], $a[1], $a[2]]);
        if ($floor !== null) {
            $candidates = array_values(array_filter($candidates, fn (array $c) => [$c[0], $c[1], $c[2]] > $floor));
        }
        $more = $floor !== null || count($candidates) > $query->limit;
        $candidates = array_slice($candidates, 0, $query->limit);

        // Present per source, once each, with only the items that made the page.
        $bySource = [];
        foreach ($candidates as [, $key, $id, $item, $source]) {
            $bySource[$key]['source'] = $source;
            $bySource[$key]['items'][$id] = $item;
        }
        $presented = [];
        foreach ($bySource as $key => ['source' => $source, 'items' => $items]) {
            $presented[$key] = $source->present($items, $actor);
        }

        $entries = [];
        foreach ($candidates as [, $key, $id]) {
            if (isset($presented[$key][$id])) {
                $entries[] = $presented[$key][$id];
            }
        }

        $this->loadAuthors($entries, $actor);

        // After the last entry shown; or, when a source stopped reading before anything made the page,
        // where it stopped (everything above that point was read and none of it may be shown).
        $last = $entries === [] ? null : $entries[count($entries) - 1];
        $next = match (true) {
            ! $more => null,
            $last !== null => Cursor::fromEntry($last),
            $floor !== null => new Cursor($floor[0], $floor[1], $floor[2]),
            default => null,
        };

        return new Page($entries, $next);
    }

    /** @param list<Entry> $entries */
    private function loadAuthors(array $entries, User $actor): void
    {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->userId !== null) {
                $ids[$entry->userId] = $entry->userId;
            }
        }
        if ($ids === []) {
            return;
        }

        // Only authors the actor may see, as core's own lists do; groups for the user serializer.
        $users = User::query()->whereVisibleTo($actor)->whereIn('users.id', array_values($ids))->with('groups')->get()->keyBy('id');
        foreach ($entries as $entry) {
            $entry->user = $entry->userId !== null ? $users->get($entry->userId) : null;
        }
    }
}
