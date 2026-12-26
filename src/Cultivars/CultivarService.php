<?php

declare(strict_types=1);

namespace SarrSelectReg\Cultivars;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\Database;
use SarrSelectReg\Core\HttpException;
use SarrSelectReg\Core\PartialDate;
use SarrSelectReg\Core\RecordCode;
use SarrSelectReg\Core\Text;
use SarrSelectReg\Core\ValidationException;
use SarrSelectReg\Plants\CultivarNameRule;
use SarrSelectReg\Plants\IcpsService;
use SarrSelectReg\Plants\Plant;
use SarrSelectReg\Plants\PlantName;
use SarrSelectReg\Plants\PlantRepository;
use SarrSelectReg\Plants\PlantStageService;
use SarrSelectReg\Plants\Stage;
use SarrSelectReg\Stages\RequestCloser;
use SarrSelectReg\Stages\StageRules;
use SarrSelectReg\Users\User;

/**
 * Rules for changing cultivar records by hand (D249):
 *
 * - Most records make themselves, when a plant reaches Cultivar
 *   (CultivarLinkService). An Admin adds one that no plant here is, such as
 *   an ICPS cultivar nobody on the site grows.
 * - Moderators and Admins fill in who raised it, where it was published, and
 *   the note.
 * - Its name and its ICPS registration are an Admin's (D100), and only while
 *   it has no plant: with one, the name is changed on the plant's Edit page
 *   (the two are one name) and the registration on the plant's ICPS page.
 * - A Moderator or Admin confirms a plant below Registered Cultivar as an
 *   ICPS cultivar that has none; the plant becomes a Registered Cultivar at
 *   once (D102). A Moderator does so for someone else's plant only, as with
 *   every stage above Select (D83). The plant of any other cultivar comes by
 *   the usual request for Cultivar.
 * - A record is never deleted here. Every change is in the change log.
 */
final class CultivarService
{
    private const ENTITY = 'cultivar';

    /** The details Moderators edit, in the form's order => the most characters each may have. */
    public const DETAILS = ['originator' => 150, 'published_in' => 300, 'note' => 2000];

    public const REASON_MAX = PlantStageService::NOTE_MAX;

    public function __construct(
        private readonly Database $db,
        private readonly CultivarRepository $cultivars,
        private readonly PlantRepository $plants,
        private readonly PlantStageService $stages,
        private readonly CultivarNameRule $nameRule,
        private readonly RequestCloser $requestCloser,
        private readonly ChangeLog $changeLog
    ) {
    }

    /** May this person add a cultivar that has no plant here? */
    public function canAdd(?User $user): bool
    {
        return $user !== null && $user->isAdmin() && !$user->isBlocked;
    }

    /** May this person change the details of a cultivar? */
    public function canEdit(?User $user): bool
    {
        return $user !== null && $user->canModerate() && !$user->isBlocked;
    }

    /** May this person change the name and the ICPS registration here? Not while the cultivar has a plant. */
    public function canChangeName(?User $user, Cultivar $cultivar): bool
    {
        return $this->canAdd($user) && $this->cultivars->confirmedPlantId($cultivar->id) === null;
    }

    /** May this person confirm a plant as this cultivar from its page? */
    public function canConfirm(?User $user, Cultivar $cultivar): bool
    {
        return $this->canEdit($user) && $cultivar->icpsRegistered && $this->cultivars->confirmedPlantId($cultivar->id) === null;
    }

    /**
     * Add a cultivar that no plant on this site is.
     *
     * @param array<string, mixed> $input name, icps_registered, icps_name, icps_note, originator, published_in, published_date[], note
     * @throws ValidationException|HttpException
     */
    public function add(User $actor, array $input): Cultivar
    {
        if (!$this->canAdd($actor)) {
            throw HttpException::forbidden('Only an Admin adds a cultivar that has no plant here. A plant that reaches Cultivar gets its record by itself.')
                ->withBackLink('/cultivars', 'Cultivars');
        }

        return $this->db->transaction(function () use ($actor, $input): Cultivar {
            $columns = $this->validated($input, true, null);
            $id = $this->cultivars->create($columns, $actor->id);
            $this->changeLog->record($actor->id, 'create', self::ENTITY, $id, 'name', null, self::text($columns['name']), 'added without a plant');
            if ($columns['icps_name'] !== null) {
                $this->changeLog->record($actor->id, 'icps_set', self::ENTITY, $id, 'icps_name', null, (string) $columns['icps_name'], self::text($columns['icps_note']));
            }

            return $this->existing($id);
        });
    }

    /**
     * Change a cultivar's details, and its name and ICPS registration when
     * this person may (canChangeName()); otherwise those two are not read.
     *
     * @param array<string, mixed> $input as add()
     * @return bool true when anything changed
     * @throws ValidationException|HttpException
     */
    public function update(User $actor, int $id, array $input): bool
    {
        if (!$this->canEdit($actor)) {
            throw HttpException::forbidden('Only Moderators and Admins change a cultivar\'s record.')
                ->withBackLink('/cultivars', 'Cultivars');
        }

        return $this->db->transaction(function () use ($actor, $id, $input): bool {
            $cultivar = $this->existing($id);
            $columns = $this->validated($input, $this->canChangeName($actor, $cultivar), $cultivar);
            $before = self::columnsOf($cultivar);
            $changes = array_filter(
                $columns,
                static fn (mixed $value, string $column): bool => $value !== $before[$column],
                ARRAY_FILTER_USE_BOTH
            );
            if ($changes === []) {
                return false;
            }
            $this->cultivars->update($id, $changes, $actor->id);
            foreach (array_diff_key($changes, ['name_key' => 1, 'icps_name_key' => 1, 'icps_registered' => 1]) as $column => $value) {
                $action = match (true) {
                    $column !== 'icps_name' => 'edit',
                    $value === null         => 'icps_clear',
                    default                 => 'icps_set',
                };
                $this->changeLog->record($actor->id, $action, self::ENTITY, $id, $column, self::text($before[$column]), self::text($value));
            }

            return true;
        });
    }

    /**
     * Confirm a plant as the plant of an ICPS cultivar that has none. It
     * becomes a Registered Cultivar at once.
     *
     * @param string $plantCode the plant's ID as typed
     * @throws ValidationException|HttpException
     */
    public function confirm(User $actor, int $id, string $plantCode, string $reason): Plant
    {
        if (!$this->canEdit($actor)) {
            throw HttpException::forbidden('Only a Moderator or Admin confirms the plant of a cultivar.')
                ->withBackLink('/cultivars', 'Cultivars');
        }
        $reason = Text::oneLine($reason);
        $plantId = RecordCode::parse(Plant::CODE_PREFIX, $plantCode);
        $errors = [];
        if ($plantId === null) {
            $errors['plant_code'] = 'Enter the ID of a plant, for example SARR-000012.';
        }
        if ($reason === '') {
            $errors['reason'] = 'Say how you know that it is this clone.';
        } elseif (mb_strlen($reason) > self::REASON_MAX) {
            $errors['reason'] = 'The reason can be at most ' . self::REASON_MAX . ' characters.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->db->transaction(function () use ($actor, $id, $plantId, $reason): Plant {
            $cultivar = $this->existing($id);
            if (!$this->canConfirm($actor, $cultivar)) {
                throw new ValidationException(['form' => $cultivar->icpsRegistered
                    ? "{$cultivar->quotedName()} has its plant already."
                    : "{$cultivar->quotedName()} is not registered with the ICPS. Its plant comes by a request for Cultivar."]);
            }
            $plant = $this->plants->find($plantId);
            $problem = $this->confirmProblem($actor, $cultivar, $plant);
            if ($plant === null || $problem !== null) {
                throw new ValidationException(['plant_code' => (string) $problem]);
            }

            $this->stages->moveForIcps($actor, $plant, Stage::RegisteredCultivar, "Confirmed as {$cultivar->quotedName()} ({$cultivar->code()}): $reason");
            $this->requestCloser->forPlant($plant->id, $actor->id, RequestCloser::PLACED_DIRECTLY);

            return $this->plants->find($plant->id) ?? $plant;
        });
    }

    /** Why this plant cannot be confirmed as this cultivar by this person, as a sentence; null when it can. */
    private function confirmProblem(User $actor, Cultivar $cultivar, ?Plant $plant): ?string
    {
        return match (true) {
            $plant === null => 'There is no plant with that ID.',
            $plant->isRemoved() => "{$plant->code()} has been removed.",
            $plant->isConfirmed() => "{$plant->code()} is the plant of another cultivar, " . Cultivar::quoted((string) $plant->cultivarName) . " ({$plant->cultivarCode()}).",
            $plant->createdBy === $actor->id && !$actor->isAdmin() => "You added {$plant->code()}, so another Moderator or an Admin confirms it.",
            PlantName::key($plant->cloneName) !== $cultivar->nameKey => "The clone name of {$plant->code()} is "
                . ($plant->cloneName === null ? 'empty' : "\u{201C}{$plant->cloneName}\u{201D}")
                . ". Make it \u{201C}{$cultivar->name}\u{201D} on the plant's Edit page first.",
            default => $this->nameRule->problemFor($plant, Stage::RegisteredCultivar),
        };
    }

    /**
     * The form as columns of the cultivars table.
     *
     * @param array<string, mixed> $input
     * @param bool                 $withName true to read the name and the ICPS registration too
     * @param Cultivar|null        $edited   the record being changed, or null for a new one
     * @return array<string, int|string|null>
     * @throws ValidationException
     */
    private function validated(array $input, bool $withName, ?Cultivar $edited): array
    {
        $errors = [];
        $columns = $withName ? $this->nameColumns($input, $edited, $errors) : [];
        foreach (self::DETAILS as $field => $max) {
            $typed = is_string($input[$field] ?? null) ? $input[$field] : '';
            $text = $field === 'note' ? Text::manyLines($typed) : Text::oneLine($typed);
            if (mb_strlen($text) > $max) {
                $errors[$field] = "This can be at most $max characters.";
            }
            $columns[$field] = $text === '' ? null : $text;
        }
        try {
            $columns['published_date'] = PartialDate::fromFormArray($input['published_date'] ?? [])?->toStored();
        } catch (\InvalidArgumentException $error) {
            $errors['published_date'] = $error->getMessage();
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $columns;
    }

    /**
     * The name and the ICPS registration, checked.
     *
     * @param array<string, mixed>  $input
     * @param array<string, string> $errors
     * @return array<string, int|string|null>
     */
    private function nameColumns(array $input, ?Cultivar $edited, array &$errors): array
    {
        $text = static fn (string $field): string => is_string($input[$field] ?? null) ? $input[$field] : '';
        $name = PlantName::clean($text('name'));
        $key = (string) PlantName::key($name);
        $other = $name === '' ? null : $this->cultivars->named($key);
        if ($name === '') {
            $errors['name'] = 'Enter the cultivar\'s name.';
        } elseif (mb_strlen($name) > PlantName::PART_MAX) {
            $errors['name'] = 'The name can be at most ' . PlantName::PART_MAX . ' characters.';
        } elseif ($other !== null && $other->id !== $edited?->id) {
            $errors['name'] = "There is already a cultivar {$other->quotedName()} ({$other->code()}). Each name is used once.";
        }

        $icps = [null, null];
        if (!empty($input['icps_registered'])) {
            try {
                $icps = IcpsService::validated($text('icps_name'), $text('icps_note'));
            } catch (ValidationException $error) {
                $errors += $error->errors();
            }
        }

        return ['name' => $name, 'name_key' => $key] + IcpsService::columns(...$icps);
    }

    /** @return array<string, int|string|null> a record as the columns validated() gives */
    private static function columnsOf(Cultivar $cultivar): array
    {
        return [
            'name'           => $cultivar->name,
            'name_key'       => $cultivar->nameKey,
            'originator'     => $cultivar->originator,
            'published_in'   => $cultivar->publishedIn,
            'published_date' => $cultivar->publishedDate?->toStored(),
            'note'           => $cultivar->note,
        ] + IcpsService::columns($cultivar->icpsName, $cultivar->icpsNote);
    }

    /** A column's value as the change log keeps it. */
    private static function text(int|string|null $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /** @return array<string, mixed> a record as the form's values; an empty form for null */
    public static function toFormInput(?Cultivar $cultivar): array
    {
        return [
            'name'            => (string) $cultivar?->name,
            'icps_registered' => (bool) $cultivar?->icpsRegistered,
            'icps_name'       => (string) $cultivar?->icpsName,
            'icps_note'       => (string) $cultivar?->icpsNote,
            'originator'      => (string) $cultivar?->originator,
            'published_in'    => (string) $cultivar?->publishedIn,
            'published_date'  => $cultivar?->publishedDate?->toFormArray() ?? [],
            'note'            => (string) $cultivar?->note,
        ];
    }

    private function existing(int $id): Cultivar
    {
        return $this->cultivars->find($id) ?? throw HttpException::notFound('That cultivar does not exist.');
    }
}
