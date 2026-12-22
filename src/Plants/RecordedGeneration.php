<?php

declare(strict_types=1);

namespace SarrSelectReg\Plants;

use SarrSelectReg\Crosses\ParentName;

/**
 * The generation recorded for a cross or a plant, and for a backcross which of
 * its two parents it goes back to (D230). A record with none has null instead
 * of an object.
 *
 * Directional Crosses and plants entered directly store it in the same two
 * columns, generation and backcross_to, so what is typed, stored, shown and
 * logged is worked out here for both. No database.
 */
final class RecordedGeneration
{
    /** The sides backcross_to may name, as value => words. */
    public const SIDES = ['pod' => 'Pod parent', 'pollen' => 'Pollen parent'];

    /** @param string|null $backcrossTo 'pod' or 'pollen'; null when it is no backcross, or the side was not said */
    public function __construct(
        public readonly Generation $generation,
        public readonly ?string $backcrossTo = null
    ) {
    }

    /** From the two stored columns; null when no generation is recorded. */
    public static function fromColumns(?string $generation, ?string $backcrossTo): ?self
    {
        return $generation === null ? null : new self(Generation::from($generation), $backcrossTo);
    }

    /**
     * The two table columns from a submitted form. A problem is added to
     * $errors under the field's name.
     *
     * "Crossed back to" is dropped without a word where it has no meaning,
     * because the form hides it there: the generation is not a backcross, or
     * the record has no two parents to choose from (a self, or a plant not
     * from a recorded cross).
     *
     * @param array<string, mixed>  $input         generation, backcross_to
     * @param bool                  $hasTwoParents whether the record being saved has two parents
     * @param array<string, string> $errors
     * @return array{generation: ?string, backcross_to: ?string}
     */
    public static function columnsFrom(array $input, bool $hasTwoParents, array &$errors): array
    {
        $typed = (string) ($input['generation'] ?? '');
        $generation = Generation::tryFrom($typed);
        if ($typed !== '' && $generation === null) {
            $errors['generation'] = 'Choose a generation from the list.';
        }

        $side = (string) ($input['backcross_to'] ?? '');
        if ($side === '' || !$hasTwoParents || $generation?->isBackcross() !== true) {
            $side = null;
        } elseif (!isset(self::SIDES[$side])) {
            $errors['backcross_to'] = 'Choose the pod parent or the pollen parent.';
            $side = null;
        }

        return ['generation' => $generation?->value, 'backcross_to' => $side];
    }

    /**
     * The two columns of a record as it is stored; both null for null.
     *
     * @return array{generation: ?string, backcross_to: ?string}
     */
    public static function columnsOf(?self $recorded): array
    {
        return ['generation' => $recorded?->generation->value, 'backcross_to' => $recorded?->backcrossTo];
    }

    /**
     * The two columns as form values, '' for none.
     *
     * @return array{generation: string, backcross_to: string}
     */
    public static function toFormInput(?self $recorded): array
    {
        return array_map('strval', self::columnsOf($recorded));
    }

    /** A value of one of the two columns in words, for the change log. */
    public static function columnInWords(string $column, ?string $value): ?string
    {
        return match (true) {
            $value === null           => null,
            $column === 'generation'  => Generation::from($value)->label(),
            default                   => self::SIDES[$value],
        };
    }

    /**
     * What to say after an edit that changed a parent and left the generation
     * as it was: it is kept, because it may still be right, and the person is
     * asked to check it. Null when there is nothing to check.
     *
     * @param string|null $parentsBefore "pod × pollen" before the edit, null for none
     */
    public static function noteAfterParentChange(?self $before, ?self $after, ?string $parentsBefore, ?string $parentsAfter): ?string
    {
        if ($after === null || $before?->generation !== $after->generation
            || ParentName::key((string) $parentsBefore) === ParentName::key((string) $parentsAfter)) {
            return null;
        }

        return "The parents changed, and the generation is still {$after->generation->label()}. If that no longer fits, press Edit and change it.";
    }

    /**
     * As the pages show it: "F2", or "Backcross (BC1) to Leucophylla Covington"
     * with the name of the parent it goes back to.
     */
    public function line(?string $podParent, ?string $pollenParent): string
    {
        $parent = match ($this->backcrossTo) {
            'pod'    => $podParent,
            'pollen' => $pollenParent,
            default  => null,
        };

        return $parent === null
            ? $this->generation->label()
            : "Backcross ({$this->generation->shortLabel()}) to {$parent}";
    }

    /** In a sentence, without a parent's name: "F2", "BC1 to the pod parent". */
    public function phrase(): string
    {
        return $this->generation->shortLabel()
            . ($this->backcrossTo === null ? '' : ' to the ' . lcfirst(self::SIDES[$this->backcrossTo]));
    }

    /** The same for the reciprocal cross, whose parents stand the other way round. */
    public function forReciprocal(): self
    {
        return new self($this->generation, match ($this->backcrossTo) {
            'pod'    => 'pollen',
            'pollen' => 'pod',
            default  => null,
        });
    }

    public function equals(?self $other): bool
    {
        return $this->generation === $other?->generation && $this->backcrossTo === $other->backcrossTo;
    }
}
