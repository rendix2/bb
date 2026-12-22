<?php declare(strict_types=1);

namespace App\Model\Facade;

class CategoryFacade
{
    /**
     * @param array<mixed> $categories
     * @return array<mixed>
     */
    public function createCategories(array $categories, int $parentId) : array
    {
        $result = [];

        foreach ($categories as $category) {
            if ($category?->parent?->id === $parentId) {
                $result[$category->id] = $category;
                $result[$category->id]['childs'] = $this->createCategories(
                    $categories,
                    $category->id
                );
            }
        }

        return $result;
    }
}
