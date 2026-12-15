<?php

namespace Doctrine1\Query;

/**
 * Semijoin strategies of the SEMIJOIN and NO_SEMIJOIN optimizer hints
 */
enum SemijoinStrategy: string
{
    case DuplicateWeedout = 'DUPSWEEDOUT';
    case FirstMatch = 'FIRSTMATCH';
    case LooseScan = 'LOOSESCAN';
    case Materialization = 'MATERIALIZATION';
}
