<?php

declare(strict_types=1);

namespace App\Source;

/**
 * The data models that the sources publish, at the version that the sources
 * use.
 */
final class ModelContext
{
    /*
     * The refs: change these by hand.
     *
     * The ref of a model is a tag with a version, or a commit. To move a model
     * to a new version, change its ref here, and run the command
     * app:model:metadata. A branch, for example "master", can change, so the
     * app refuses it. Smart Data Models has no tag for each model, so the
     * parking models use a commit.
     */

    private const string BENCH_REF = 'Bench/v0.0.1';

    private const string PUBLIC_TOILET_REF = 'PublicToilet/v0.0.2';

    private const string PARKING_REF = 'be8db6f7ae5a1e015555b787f9abbb5aefb2633b';

    /*
     * Made from the refs: do not change these for a new version.
     */

    /**
     * The context URL of Bench, for the #[Definition] of a source.
     */
    public const string BENCH = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest/context.jsonld';

    /**
     * The context URL of PublicToilet, for the #[Definition] of a source.
     */
    public const string PUBLIC_TOILET = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest/context.jsonld';

    /**
     * The context URL of OffStreetParking, OnStreetParking and ParkingSpot, for the #[Definition] of a source.
     */
    public const string PARKING = 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/context.jsonld';

    /**
     * The ref, the context, schema.json and model.yaml of each model, for the
     * metadata of the data models.
     *
     * @var array<string, array{ref: string, context: string, schema: string, model: string}>
     */
    public const array MODELS = [
        'Bench' => [
            'ref' => self::BENCH_REF,
            'context' => self::BENCH,
            'schema' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest/Bench/schema.json',
            'model' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest/Bench/model.yaml',
        ],
        'PublicToilet' => [
            'ref' => self::PUBLIC_TOILET_REF,
            'context' => self::PUBLIC_TOILET,
            'schema' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest/PublicToilet/schema.json',
            'model' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest/PublicToilet/model.yaml',
        ],
        'OffStreetParking' => [
            'ref' => self::PARKING_REF,
            'context' => self::PARKING,
            'schema' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OffStreetParking/schema.json',
            'model' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OffStreetParking/model.yaml',
        ],
        'OnStreetParking' => [
            'ref' => self::PARKING_REF,
            'context' => self::PARKING,
            'schema' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OnStreetParking/schema.json',
            'model' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OnStreetParking/model.yaml',
        ],
        'ParkingSpot' => [
            'ref' => self::PARKING_REF,
            'context' => self::PARKING,
            'schema' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/ParkingSpot/schema.json',
            'model' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/ParkingSpot/model.yaml',
        ],
    ];
}
