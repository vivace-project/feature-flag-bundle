<?php

declare(strict_types=1);

namespace App\Controller;

use Vivace\FeatureFlagBundle\Attribute\FeatureDisabled;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Symfony\Component\HttpFoundation\Response;

#[FeatureEnabled(name: 'missionDocuments')]
final class MissionController
{
    #[FeatureDisabled(name: 'legacyMode')]
    public function documents(): Response
    {
        return new Response('Mission documents');
    }
}
