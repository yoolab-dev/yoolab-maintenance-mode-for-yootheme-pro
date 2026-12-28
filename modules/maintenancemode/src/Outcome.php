<?php

declare(strict_types=1);

namespace MaintenanceMode;

enum Outcome
{
    /** Handle the request normally. */
    case Pass;

    /** Render the chosen page instead of what was asked for. */
    case ServePage;

    /** An API request while closed: answer with an error and no content. */
    case Refuse;
}
