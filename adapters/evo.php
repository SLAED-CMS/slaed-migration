<?php
namespace SlaedMove;
function evoBatch(string $mode,int $last,int &$total): array {
    return documentBatch(true,$mode,$last);
}
