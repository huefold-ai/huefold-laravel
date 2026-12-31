<?php

namespace HueFold\Laravel\Resources;

/**
 * 3D Element Studio. Every call answers 404 while the studio is switched off
 * for the installation, so treat a 404 on `options()` as "not turned on here"
 * rather than a bad path.
 *
 * An angle is `['turn' => degrees, 'tilt' => degrees, 'zoomPercent' => 100]`;
 * the zoom field is `zoomPercent`, never `zoom`. A look is
 * `['lighting' => id, 'shadow' => bool, 'colours' => [['slot' => …, 'colour' => '#rrggbb']]]`.
 */
class ThreeD extends Resource
{
    /** Categories, lightings, materials, limits, the default angle and look, and what each AI step costs. */
    public function options(): array
    {
        return $this->client->data('GET', '/three-d/options');
    }

    /** The built-in elements as cards. Their ids are `builtin:<key>`. */
    public function library(array $params = []): array
    {
        return $this->client->data('GET', '/three-d/library', $params);
    }

    /** Your saved 3D elements. */
    public function list(): array
    {
        return $this->client->data('GET', '/three-d');
    }

    public function get(string $elementId): array
    {
        return $this->client->data('GET', '/three-d/'.self::id($elementId));
    }

    public function create(array $params): array
    {
        return $this->client->data('POST', '/three-d', body: $params);
    }

    public function update(string $elementId, array $params): array
    {
        return $this->client->data('PUT', '/three-d/'.self::id($elementId), body: $params);
    }

    public function delete(string $elementId): array
    {
        return $this->client->data('DELETE', '/three-d/'.self::id($elementId));
    }

    /** Bring in a model file of your own. Size limits are in options(). */
    public function import(array $params): array
    {
        return $this->client->data('POST', '/three-d/import', body: $params);
    }

    /** Draw a picture of an element at an angle, with a look. */
    public function render(array $params): array
    {
        return $this->client->data('POST', '/three-d/render', body: $params);
    }

    /** Build an element from parts you describe. */
    public function build(array $params): array
    {
        return $this->client->data('POST', '/three-d/build', body: $params);
    }

    /** Spends AI credits: have the AI build the element from a prompt. */
    public function buildWithAi(array $params): array
    {
        return $this->client->data('POST', '/three-d/build/ai', body: $params);
    }

    /** Spends AI credits: AI pictures of a 3D element. */
    public function aiPictures(array $params): array
    {
        return $this->client->data('POST', '/three-d/ai/pictures', body: $params);
    }

    /** Spends AI credits: start a run that turns a photo into a 3D element. */
    public function fromPicture(array $params): array
    {
        return $this->client->data('POST', '/three-d/ai/from-picture', body: $params);
    }

    /** How an AI 3D run is getting on. Run ids are `t3r_<uuid>`. */
    public function run(string $runId): array
    {
        return $this->client->data('GET', '/three-d/ai/runs/'.self::id($runId));
    }

    /** Turn a finished run into a saved 3D element. */
    public function keepRunModel(string $runId, array $params = []): array
    {
        return $this->client->data('POST', '/three-d/ai/runs/'.self::id($runId).'/model', body: $params);
    }

    /** Put a 3D element on a design's page as a layer. */
    public function place(string $designId, array $params): array
    {
        return $this->client->data('POST', '/designs/'.self::id($designId).'/three-d', body: $params);
    }

    /** A set: several elements that belong together. */
    public function createSet(array $params): array
    {
        return $this->client->data('POST', '/three-d/sets', body: $params);
    }

    public function marketplace(array $params = []): array
    {
        return $this->client->data('GET', '/three-d/marketplace', $params);
    }

    /** Offer one of your elements for sale. It goes to review. */
    public function sell(string $elementId, array $listing): array
    {
        return $this->client->data('POST', '/three-d/'.self::id($elementId).'/listing', body: $listing);
    }
}
