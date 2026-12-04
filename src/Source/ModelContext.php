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
     * The ref of a model is a tag with a version, or a commit. To move a model
     * to a new version, change its ref here, and run the command
     * app:model:metadata. Do not use a branch, for example "master",
     * because a branch can change. Smart Data Models has no tag for each
     * model, so the parking models use a commit.
     */

    private const string BENCH_REF = 'Bench/v0.0.1';

    private const string PUBLIC_TOILET_REF = 'PublicToilet/v0.0.2';

    private const string PARKING_REF = 'be8db6f7ae5a1e015555b787f9abbb5aefb2633b';

    /*
     * The context URL for the #[Definition] of a source.
     */

    public const string BENCH = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest/context.jsonld';

    public const string PUBLIC_TOILET = 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest/context.jsonld';

    public const string PARKING = 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/context.jsonld';

    /**
     * The ref, the context and the folder of each model, for the metadata of
     * the data models. The folder has schema.json and model.yaml.
     *
     * @var array<string, array{ref: string, context: string, folder: string}>
     */
    public const array MODELS = [
        'Bench' => ['ref' => self::BENCH_REF, 'context' => self::BENCH, 'folder' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::BENCH_REF.'/dataModel.PointOfInterest/Bench'],
        'PublicToilet' => ['ref' => self::PUBLIC_TOILET_REF, 'context' => self::PUBLIC_TOILET, 'folder' => 'https://raw.githubusercontent.com/itk-enter/data-models/'.self::PUBLIC_TOILET_REF.'/dataModel.PointOfInterest/PublicToilet'],
        'OffStreetParking' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'folder' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OffStreetParking'],
        'OnStreetParking' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'folder' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/OnStreetParking'],
        'ParkingSpot' => ['ref' => self::PARKING_REF, 'context' => self::PARKING, 'folder' => 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/'.self::PARKING_REF.'/ParkingSpot'],
    ];
}
