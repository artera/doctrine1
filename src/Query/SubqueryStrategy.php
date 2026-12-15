<?php

namespace Doctrine1\Query;

/**
 * Strategies of the SUBQUERY optimizer hint
 */
enum SubqueryStrategy: string
{
    case IntoExists = 'INTOEXISTS';
    case Materialization = 'MATERIALIZATION';
}
