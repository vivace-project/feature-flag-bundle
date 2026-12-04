<?php

declare(strict_types=1);

namespace App\Service\Feature;

/**
 * The feature names of the project, as constants for PHP and for the YAML keys (!php/const).
 */
final class FeatureFlags
{
    public const TEST = 'test';
    public const MISSION_DOCUMENTS = 'missionDocuments';
    public const MISSION_TYPE_CONTEXT = 'missionTypeContext';
    public const MISSION_FLAGS_ICONS = 'missionFlagsIcons';
}
