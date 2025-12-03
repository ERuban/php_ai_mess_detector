<?php

declare(strict_types=1);

namespace AiMessDetector\Core\Metric;

enum SymbolType: string
{
    case Method = 'method';
    case Class_ = 'class';
    case File = 'file';
    case Namespace_ = 'namespace';
}
