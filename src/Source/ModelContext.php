<?php

declare(strict_types=1);

namespace App\Source;

/**
 * The JSON-LD context of each data model that the sources publish, at the
 * version that the sources use.
 *
 * A production source and its test source use the same constant, so they
 * cannot use different versions. To move the sources of a model to a new
 * version, change the tag or the commit here. Then run the command
 * app:model:metadata. A context URL must have a tag or a commit, not a
 * branch, so that the model does not change without a change here.
 */
final class ModelContext
{
    /**
     * Bench, in the data models of enter.
     */
    public const string BENCH = 'https://raw.githubusercontent.com/itk-enter/data-models/Bench/v0.0.1/dataModel.PointOfInterest/context.jsonld';

    /**
     * PublicToilet, in the data models of enter.
     */
    public const string PUBLIC_TOILET = 'https://raw.githubusercontent.com/itk-enter/data-models/PublicToilet/v0.0.2/dataModel.PointOfInterest/context.jsonld';

    /**
     * OffStreetParking, OnStreetParking and ParkingSpot, in Smart Data Models.
     * Smart Data Models has no tag for each model, so the URL has a commit.
     */
    public const string PARKING = 'https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/be8db6f7ae5a1e015555b787f9abbb5aefb2633b/context.jsonld';
}
