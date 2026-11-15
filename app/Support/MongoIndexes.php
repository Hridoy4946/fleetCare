<?php
namespace App\Support;
use MongoDB\Collection;
class MongoIndexes
{
    /** Reuse an equivalent index created under either branch's name. */
    public static function ensure(Collection $collection, array $keys, array $options=[]): void
    {
        try {
            foreach($collection->listIndexes() as $index) {
                if($index->getKey()===$keys && $index->isUnique()===(bool)($options['unique'] ?? false)) return;
            }
        } catch (\MongoDB\Driver\Exception\CommandException $e) {
            if($e->getCode()!==26) throw $e; // A new collection has no indexes yet.
        }
        $collection->createIndex($keys,$options);
    }
}
