<?php
class EventEmitter
{
    private array $listeners = [];

    public function on(string $event, callable $handler): void
    {
        $this->listeners[$event][] = $handler;
    }

    public function emit(string $event, array $data = []): array
    {
        $results = [];
        foreach ($this->listeners[$event] ?? [] as $handler) {
            $results[] = $handler($data);
        }
        return $results;
    }
}
