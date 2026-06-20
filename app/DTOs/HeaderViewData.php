<?php

namespace App\DTOs;

final readonly class HeaderViewData
{
    public function __construct(
        public string $profileImage,
        public string $profileName,
        public string $profileRole,
        public string $attendanceButtonLabel,
        public string $attendanceButtonType,
        public bool $attendanceButtonDisabled,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toViewData(): array
    {
        return [
            'profileImage' => $this->profileImage,
            'profileName' => $this->profileName,
            'profileRole' => $this->profileRole,
            'attendanceButtonLabel' => $this->attendanceButtonLabel,
            'attendanceButtonType' => $this->attendanceButtonType,
            'attendanceButtonDisabled' => $this->attendanceButtonDisabled,
        ];
    }
}
