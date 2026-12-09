<?php

namespace App\Support\Scramble;

use App\Traits\RespondsToInertia;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\FunctionType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Type;

/**
 * Tells Scramble what inertiaOr() sends an API client.
 *
 * The helper returns `mixed`, so without this every endpoint that uses it is
 * published with an empty response body and a bare 200, whatever it really
 * answers. API clients only ever reach the third argument, so its return type
 * is the documented one.
 */
class InertiaOrReturnType implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return in_array(RespondsToInertia::class, class_uses_recursive($type->name), true);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if ($event->getName() !== 'inertiaOr') {
            return null;
        }

        $apiResponse = $event->getArg('apiResponse', 2);

        return $apiResponse instanceof FunctionType ? $apiResponse->getReturnType() : null;
    }
}
