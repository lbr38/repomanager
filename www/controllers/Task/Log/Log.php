<?php

namespace Controllers\Task\Log;

class Log
{
    protected $model;
    protected $taskId;

    public function __construct(int $taskId)
    {
        $this->taskId = $taskId;
        $this->model = new \Models\Task\Log\Log($taskId);
    }
}
