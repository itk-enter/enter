<?php

declare(strict_types=1);

namespace App\Source;

/**
 * The data models that the sources publish, at the version that the sources
 * use. This is the only place of the version of a model.
 *
 * The ref of each model is a tag with a version or a commit, so the model
 * does not change without a change here. A branch, for example "master", can
 * change. To move a model to a new version, change its ref here, and run the
 * command app:model:metadata.
 *
 * The sources use the context constants in their #[Definition], so a
 * production source and its test source use the same version. MODELS gives
 * the files of each model, for the metadata of the data models.
 */
final class ModelContext
{
    private const string BENCH_REF = 'Bench/v0.0.1';

    private const string PUBLIC_TOILET_REF = 'PublicToilet/v0.0.2';

    /**
     * Smart Data Models has no tag for each model, so the ref is a commit.
     */
    private const string PARKING_REF = 'be8db6f7ae5a1e015555b787f9abbb5aefb2633b';

    private const string BENCH_BASE = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest';

    private const string PUBLIC_TOILET_BASE = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest';

    private const string PARKING_BASE = 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF;

    /**
     * Bench, in the data models of enter.
     */
    public const string BENCH = self::BENCH_BASE.'/context.jsonld';

    /**
     * PublicToilet, in the data models of enter.
     */
    public const string PUBLIC_TOILET = self::PUBLIC_TOILET_BASE.'/context.jsonld';

    /**
     * OffStreetParking, OnStreetParking and ParkingSpot, in Smart Data Models.
     */
    public const string PARKING = self::PARKING_BASE.'/context.jsonld';

    /**
     * The ref, the context, schema.json and model.yaml of each model.
     *
     * @var array<string, array{ref: string, context: string, schema: string, model: string}>
     */
    public const array MODELS = [
        'Bench' => ['ref' => self::BENCH_REF, 'context' => self::BENCH, 'schema' => self::BENCH_BASE.'/Bench/schema.json', 'model' => self::BENCH_BASE.'/Bench/model.yaml'],
        'PublicToilet' => ['ref' => self::PUBLIC_TOILET_REF, 'context' => self::PUBLIC_TOILET, 'schema' => self::PUBLIC_TOILET_BASE.'/PublicToilet/schema.json', 'model' => self::PUBLIC_TOILET_BASE.'/PublicToilet/model.yaml'],
        'OffStreetParking' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'schema' => self::PARKING_BASE.'/OffStreetParking/schema.json', 'model' => self::PARKING_BASE.'/OffStreetParking/model.yaml'],
        'OnStreetParking' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'schema' => self::PARKING_BASE.'/OnStreetParking/schema.json', 'model' => self::PARKING_BASE.'/OnStreetParking/model.yaml'],
        'ParkingSpot' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'schema' => self::PARKING_BASE.'/ParkingSpot/schema.json', 'model' => self::PARKING_BASE.'/ParkingSpot/model.yaml'],
    ];
}
