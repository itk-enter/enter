<?php

declare(strict_types=1);

namespace App\Contribution;

/**
 * A client that posts entities: an app with an API key.
 *
 * The application stores only the SHA-256 hash of the key. A key is a long
 * random string, not a password that a person chooses, so a fast hash is
 * safe. The command app:contribution:key makes a key and its hash.
 */
final readonly class ContributionClient
{
    /**
     * @param string      $id      the id of the client, for example "park-app"
     * @param string|null $keyHash the SHA-256 hash of the key, or null if the client has no key
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $publisher,
        public ?string $contact,
        public ?string $licence,
        public ?string $keyHash,
    ) {
    }

    /**
     * The hash of a key, as the config stores it.
     */
    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /**
     * Tells if a key is the key of the client. A client without a key accepts
     * no key.
     */
    public function hasKey(string $key): bool
    {
        return null !== $this->keyHash && hash_equals($this->keyHash, self::hash($key));
    }
}
