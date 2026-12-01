<?php

namespace App\Push;

/**
 * What a push notification shows, as the service worker reads it: one notification per tag, so a
 * second change to an event replaces the first instead of piling up.
 */
final readonly class PushMessage implements \JsonSerializable
{
    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public string $tag,
    ) {}

    public function jsonSerialize(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'tag' => $this->tag];
    }
}
