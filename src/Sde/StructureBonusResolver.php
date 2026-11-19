<?php

namespace IndustryManager\Sde;

/**
 * Works out what each structure and rig in industryModifierSources is worth.
 *
 * A structure carries its bonus itself: the Raitaru's material attribute is
 * 0.99, a plain multiplier. A rig does not. industryModifierSources names an
 * attribute of the structure the rig is fitted to, and one of the rig's own
 * dogma effects fills it, post-percent, from an attribute the rig carries
 * (-2.0 for a material rig). A second effect multiplies that percent by the
 * structure's securityModifier, which comes from the rig's high, low and null
 * security attributes. Reading the chain from the data, rather than keeping a
 * list of attribute ids, means new rigs need no code change, and reaction rigs
 * get their own security scaling instead of the engineering one.
 */
class StructureBonusResolver
{
    public const SECURITY_MODIFIER = 2358;
    public const HIGH_SEC_MODIFIER = 2355;
    public const LOW_SEC_MODIFIER = 2356;
    public const NULL_SEC_MODIFIER = 2357;

    /** Dogma operations as CCP numbers them. */
    private const POST_MULTIPLY = 4;
    private const POST_PERCENT = 6;

    /**
     * @param  array[]  $modifiers  rows from SdeRows::modifierSources()
     * @param  array<int,array{attributes:array<int,float>, effects:int[]}>  $dogma  per source type
     * @param  array<int,array[]>  $effects  effect id => its modifierInfo list
     * @param  array<int,float|null>  $defaults  attribute id => default value
     * @return array{rows:array[], unresolved:array[]}
     */
    public static function resolve(array $modifiers, array $dogma, array $effects, array $defaults): array
    {
        $rows = [];
        $unresolved = [];

        foreach ($modifiers as $m) {
            $source = $m['source_type_id'];
            $attributes = $dogma[$source]['attributes'] ?? [];
            $sourceEffects = $dogma[$source]['effects'] ?? [];

            $row = $m + [
                'value_attribute_id' => null,
                'kind' => null,
                'value' => null,
                'high_sec' => null,
                'low_sec' => null,
                'null_sec' => null,
            ];

            if (array_key_exists($m['attribute_id'], $attributes)) {
                $row['value_attribute_id'] = $m['attribute_id'];
                $row['kind'] = 'multiplier';
                $row['value'] = (float) $attributes[$m['attribute_id']];
                $rows[] = $row;
                continue;
            }

            $link = self::findModifier($sourceEffects, $effects, $m['attribute_id']);
            if ($link === null) {
                $unresolved[] = $m;
                continue;
            }

            [$valueAttribute, $operation] = $link;
            $value = $attributes[$valueAttribute] ?? ($defaults[$valueAttribute] ?? null);
            if ($value === null) {
                $unresolved[] = $m;
                continue;
            }

            $row['value_attribute_id'] = $valueAttribute;
            $row['kind'] = $operation === self::POST_PERCENT ? 'percent' : 'multiplier';
            $row['value'] = (float) $value;

            if ($row['kind'] === 'percent' && self::scalesWithSecurity($sourceEffects, $effects, $valueAttribute)) {
                $row['high_sec'] = self::attribute($attributes, $defaults, self::HIGH_SEC_MODIFIER);
                $row['low_sec'] = self::attribute($attributes, $defaults, self::LOW_SEC_MODIFIER);
                $row['null_sec'] = self::attribute($attributes, $defaults, self::NULL_SEC_MODIFIER);
            }

            $rows[] = $row;
        }

        return ['rows' => $rows, 'unresolved' => $unresolved];
    }

    /**
     * The rig attribute, and the operation, one of the rig's effects uses to
     * change $target on the structure.
     *
     * @return array{0:int,1:int}|null
     */
    private static function findModifier(array $sourceEffects, array $effects, int $target): ?array
    {
        foreach ($sourceEffects as $effectId) {
            foreach ($effects[$effectId] ?? [] as $info) {
                $operation = (int) ($info['operation'] ?? -1);
                if ((int) ($info['modifiedAttributeID'] ?? 0) === $target
                    && isset($info['modifyingAttributeID'])
                    && in_array($operation, [self::POST_PERCENT, self::POST_MULTIPLY], true)) {
                    return [(int) $info['modifyingAttributeID'], $operation];
                }
            }
        }

        return null;
    }

    private static function scalesWithSecurity(array $sourceEffects, array $effects, int $valueAttribute): bool
    {
        foreach ($sourceEffects as $effectId) {
            foreach ($effects[$effectId] ?? [] as $info) {
                if ((int) ($info['modifiedAttributeID'] ?? 0) === $valueAttribute
                    && (int) ($info['modifyingAttributeID'] ?? 0) === self::SECURITY_MODIFIER
                    && (int) ($info['operation'] ?? -1) === self::POST_MULTIPLY) {
                    return true;
                }
            }
        }

        return false;
    }

    /** A rig without the attribute gets the attribute's default, as dogma does. */
    private static function attribute(array $attributes, array $defaults, int $id): ?float
    {
        $value = $attributes[$id] ?? ($defaults[$id] ?? null);

        return $value === null ? null : (float) $value;
    }
}
