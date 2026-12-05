<?php

namespace App\Models;

use Database\Factories\AssessmentSchemeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $code
 * @property int $version
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property array<string, mixed> $definition
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'version', 'name', 'description', 'is_active', 'definition'])]
class AssessmentScheme extends Model
{
    /** @use HasFactory<AssessmentSchemeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_active' => 'boolean',
            'definition' => 'array',
        ];
    }

    /**
     * Scope query to active assessment schemes.
     *
     * @param  Builder<AssessmentScheme>  $query
     * @return Builder<AssessmentScheme>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Return an in-memory scheme instance with a named variant patch applied.
     */
    public function variant(string $variantKey): self
    {
        /** @var array<string, array<string, mixed>> $variants */
        $variants = $this->definition['variants'] ?? [];

        if (! array_key_exists($variantKey, $variants)) {
            throw new InvalidArgumentException("Unknown assessment scheme variant [{$variantKey}] for scheme [{$this->code}].");
        }

        return $this->withOverrides($variants[$variantKey]);
    }

    /**
     * Return a non-persisted clone with partial definition overrides merged in.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function withOverrides(array $overrides): self
    {
        $cloned = $this->replicate();
        $cloned->exists = false;
        $cloned->definition = $this->mergeDefinition($this->definition, $overrides);

        return $cloned;
    }

    /**
     * Recursively merge associative scheme arrays while replacing indexed lists.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    private function mergeDefinition(array $base, array $patch): array
    {
        foreach ($patch as $key => $value) {
            if ($key === 'components' && is_array($value) && (($patch['replace_components'] ?? false) === true)) {
                $base['components'] = $value;

                continue;
            }

            if ($key === 'groups' && is_array($value) && (($patch['replace_groups'] ?? false) === true)) {
                $base['groups'] = $value;

                continue;
            }

            if (is_array($value) && isset($base[$key]) && is_array($base[$key]) && ! array_is_list($value) && ! array_is_list($base[$key])) {
                /** @var array<string, mixed> $baseSub */
                $baseSub = $base[$key];
                /** @var array<string, mixed> $patchSub */
                $patchSub = $value;
                $base[$key] = $this->mergeDefinition($baseSub, $patchSub);
            } else {
                $base[$key] = $value;
            }
        }

        unset($base['replace_components'], $base['replace_groups']);

        return $base;
    }
}
