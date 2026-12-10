<?php

declare(strict_types=1);

namespace App\Conflation\Io;

use App\Conflation\Conflation;
use App\Contribution\ContributionDataSet;
use App\Contribution\ContributionDataSets;
use App\Source\SourceInterface;

/**
 * Describes the data set a merge publishes.
 *
 * The title and description are the merge's own. The inputs are the sources
 * and the data sets of the clients that have a model of the merge. The context
 * and the licence follow from the inputs, unless the merge names them:
 *
 * - Context: the one that the input data sets of the result model declare.
 *   All four toilet data sets declare the same PublicToilet context, so a
 *   toilet merge does not have to name one. If they declare different
 *   contexts, for example two versions of the model, the merge must name one.
 * - Licence: the one that every input data set states. If an input data set
 *   states no licence, or the input data sets state different licences, the
 *   licence is unsettled (null). It stays unsettled until the merge names
 *   one, as with a source that states no licence.
 */
final readonly class MergedDataSetFactory
{
    public function __construct(
        private ConflationFetcher $fetcher,
        private ContributionDataSets $contributions = new ContributionDataSets(),
    ) {
    }

    public function create(Conflation $conflation): MergedDataSet
    {
        $inputs = [
            ...array_map(
                static fn (SourceInterface $source): array => ['id' => $source->definition->id, 'model' => $source->definition->model, 'context' => $source->definition->contextUrl, 'licence' => $source->definition->licence],
                $this->fetcher->dataSets($conflation),
            ),
            ...array_map(
                static fn (ContributionDataSet $dataSet): array => ['id' => $dataSet->id, 'model' => $dataSet->model, 'context' => $dataSet->contextUrl, 'licence' => $dataSet->licence],
                // A test merge reads only test data sets, and the data sets of the clients are not test data sets.
                str_starts_with($conflation->id, ConflationFetcher::TEST_PREFIX) ? [] : $this->contributions->ofModels([...$conflation->defining, ...array_keys($conflation->augmenting)]),
            ),
        ];

        return new MergedDataSet(
            $conflation->id,
            $conflation->title,
            $conflation->description,
            $conflation->resultModel,
            $conflation->contextUrl ?? $this->contextUrl($conflation, $inputs),
            $conflation->licence ?? $this->licence($inputs),
            array_column($inputs, 'id'),
        );
    }

    /**
     * @param list<array{id: string, model: string, context: string, licence: string|null}> $inputs
     */
    private function contextUrl(Conflation $conflation, array $inputs): string
    {
        $contextUrls = array_values(array_unique(array_column(
            array_filter($inputs, static fn (array $input): bool => $input['model'] === $conflation->resultModel),
            'context',
        )));

        if (1 !== \count($contextUrls)) {
            throw new \LogicException(\sprintf('Merge %s reads %d data sets of %s that declare %d contexts, so it has to name its contextUrl.', $conflation->id, \count($inputs), $conflation->resultModel, \count($contextUrls)));
        }

        return $contextUrls[0];
    }

    /**
     * @param list<array{id: string, model: string, context: string, licence: string|null}> $inputs
     */
    private function licence(array $inputs): ?string
    {
        $licences = array_unique(array_column($inputs, 'licence'));

        return 1 === \count($licences) ? reset($licences) : null;
    }
}
