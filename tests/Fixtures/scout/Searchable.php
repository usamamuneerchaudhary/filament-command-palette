<?php

declare(strict_types=1);

namespace Laravel\Scout;

use Illuminate\Support\Collection;

/**
 * Stands in for laravel/scout, which is optional and not installed here.
 * Every row matches, in id order, as an index shared by all tenants would.
 */
trait Searchable
{
    /** @var array<int, int> */
    public static array $scoutTakes = [];

    public static function search(string $query): object
    {
        return new class(static::class)
        {
            private int $limit = 20;

            public function __construct(private string $model) {}

            public function take(int $limit): static
            {
                $this->limit = $limit;
                ($this->model)::$scoutTakes[] = $limit;

                return $this;
            }

            public function keys(): Collection
            {
                return ($this->model)::query()->orderBy('id')->limit($this->limit)->pluck('id');
            }
        };
    }
}
