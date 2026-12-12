<?php

declare(strict_types=1);

namespace SarrSelectReg\Users;

use SarrSelectReg\Audit\ChangeLog;
use SarrSelectReg\Core\LocalTime;
use SarrSelectReg\Core\ValidationException;

/**
 * The settings a member chooses for themself on the My account page: the
 * time zone times are shown in, whether photo uploads start with the
 * watermark box ticked, and whether they may be listed on the Growers page.
 *
 * Each setter changes one setting, writes the change log, and returns true
 * when the setting changed (false when it was already so). The account's
 * name, email address and password are in AccountService.
 */
final class AccountPreferenceService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly ChangeLog $changeLog
    ) {
    }

    /**
     * Choose the time zone the site shows times in (D13). An empty value goes
     * back to the site default.
     *
     * @return bool true when the setting changed
     * @throws ValidationException when the name is not a known time zone
     */
    public function setTimeZone(User $user, string $zoneName): bool
    {
        $zoneName = trim($zoneName);
        if ($zoneName !== '' && !LocalTime::isKnownZone($zoneName)) {
            throw new ValidationException(['time_zone' => 'Choose a time zone from the list.']);
        }
        $new = $zoneName === '' ? null : $zoneName;
        if ($new === $user->timeZone) {
            return false;
        }

        $this->users->update($user->id, ['time_zone' => $new]);
        $this->changeLog->record($user->id, 'edit', 'user', $user->id, 'time_zone', $user->timeZone, $new);

        return true;
    }

    /**
     * Choose whether the "watermark" box on the photo upload forms starts
     * ticked (D46). It changes no photo already uploaded.
     *
     * @return bool true when the setting changed
     */
    public function setWatermarkDefault(User $user, bool $watermark): bool
    {
        if ($watermark === $user->watermarkPhotos) {
            return false;
        }

        $this->users->update($user->id, ['watermark_photos' => (int) $watermark]);
        $this->changeLog->record($user->id, 'edit', 'user', $user->id, 'watermark_photos', (string) (int) $user->watermarkPhotos, (string) (int) $watermark);

        return true;
    }

    /**
     * Choose whether the member may be listed on the Growers page (D149
     * choice 5). Switching it on lists nobody by itself: the page also asks
     * for something public under the member's name (Growers\GrowerRepository).
     *
     * @return bool true when the setting changed
     */
    public function setGrowersListing(User $user, bool $listed): bool
    {
        if ($listed === $user->listOnGrowers) {
            return false;
        }

        $this->users->update($user->id, ['list_on_growers' => (int) $listed]);
        $this->changeLog->record($user->id, 'edit', 'user', $user->id, 'list_on_growers', (string) (int) $user->listOnGrowers, (string) (int) $listed);

        return true;
    }
}
