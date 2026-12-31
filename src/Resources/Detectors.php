<?php

namespace HueFold\Laravel\Resources;

/** The detectors: check a picture against a recipe and report what it found. */
class Detectors extends RecipeStudio
{
    protected function base(): string
    {
        return 'detectors';
    }

    /** Run a detector over a photo. */
    public function check(array $params): array
    {
        return $this->client->data('POST', '/detectors/check', body: $params);
    }

    /** Earlier reports, newest first. */
    public function reports(array $params = []): array
    {
        return $this->client->data('GET', '/detectors/reports', $params);
    }
}
