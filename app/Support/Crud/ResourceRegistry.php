<?php

namespace App\Support\Crud;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ResourceRegistry
{
    /** @var array<string, CrudResource> */
    private array $instances = [];

    public function keys(): array
    {
        return array_keys(config('setup.resources', []));
    }

    public function get(string $key): CrudResource
    {
        $class = config("setup.resources.{$key}") ?? throw new NotFoundHttpException();

        return $this->instances[$key] ??= app($class);
    }

    /** Resources grouped as config/setup.php 'sections'. */
    public function sections(): array
    {
        return collect(config('setup.sections', []))->map(fn (array $section) => [
            'label'       => $section['label'],
            'description' => $section['description'] ?? '',
            'resources'   => array_map(fn (string $key) => $this->get($key), $section['resources']),
        ])->all();
    }

    public function siblings(CrudResource $resource): array
    {
        foreach ($this->sections() as $section) {
            foreach ($section['resources'] as $r) {
                if ($r->key() === $resource->key()) {
                    return $section['resources'];
                }
            }
        }

        return [$resource];
    }
}
