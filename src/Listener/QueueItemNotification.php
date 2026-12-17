<?php

declare(strict_types=1);

namespace ErnestDefoe\Estuary\Listener;

use ErnestDefoe\Estuary\Event\ItemCreated;
use ErnestDefoe\Estuary\Job\SendItemCreatedNotification;
use Illuminate\Contracts\Queue\Queue;

/** Hands the new item's notification to the queue, off the request. */
class QueueItemNotification
{
    public function __construct(private readonly Queue $queue)
    {
    }

    public function handle(ItemCreated $event): void
    {
        $this->queue->push(new SendItemCreatedNotification($event->item->id));
    }
}
