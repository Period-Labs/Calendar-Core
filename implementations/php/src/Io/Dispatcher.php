<?php
declare(strict_types=1);

namespace Period\CalendarCore\Io;

use Period\CalendarCore\CalendarCoreException;

/**
 * Executes request envelopes of the IO contract:
 *   {"contract": "calendar-core-io/0.1", "operation": "...", "input": {...}}
 * and returns {"ok": true, "result": {...}} or {"ok": false, "error": {"code": "...", "message": "..."}}.
 * Handlers are registered by name so adapters can add operations without the Core depending on them.
 */
final class Dispatcher
{
    public const CONTRACT = 'calendar-core-io/0.1';

    /** @var array<string, callable(array): array> */
    private array $handlers = [];

    /** @param array<string, callable(array): array> $handlers */
    public function register(array $handlers): self
    {
        foreach ($handlers as $name => $handler) {
            if (isset($this->handlers[$name])) {
                throw new \LogicException("Operation '$name' registered twice");
            }
            $this->handlers[$name] = $handler;
        }
        return $this;
    }

    public function handle(array $request): array
    {
        try {
            $contract = $request['contract'] ?? null;
            if ($contract !== self::CONTRACT) {
                throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, 'Unsupported contract ' . json_encode($contract));
            }
            $operation = Codec::string($request, 'operation');
            $handler = $this->handlers[$operation]
                ?? throw new CalendarCoreException(CalendarCoreException::UNSUPPORTED, "Unknown operation '$operation'");
            return ['ok' => true, 'result' => $handler(Codec::object($request['input'] ?? []))];
        } catch (CalendarCoreException $e) {
            return ['ok' => false, 'error' => ['code' => $e->errorCode(), 'message' => $e->getMessage()]];
        } catch (\Throwable $e) {
            // Last line of defence (IO-05): a defect must still produce a well-formed error envelope.
            return ['ok' => false, 'error' => [
                'code' => CalendarCoreException::INTERNAL_ERROR,
                'message' => get_class($e) . ': ' . $e->getMessage(),
            ]];
        }
    }
}
