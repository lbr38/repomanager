<?php

namespace Models\Task\Log;

use Controllers\Database\Log as DbLog;
use Exception;

class SubStep extends \Models\Model
{
    /**
     *  Result of a sub step, by which the log of a step can be filtered (see getLines()):
     *  - error, warning: the sub step ended with an error or a warning
     *  - ignored:        package that is not retrieved on purpose (packages to include or exclude, invalid architecture...)
     *  - reused:         package retrieved from the previous snapshot, or already there (e.g. task resuming a previous one)
     *  - downloaded:     package downloaded
     *  The result of a package is only known from the messages logged by the tasks (Repo/Mirror, Repo/Task, Download/Parallel)
     */
    private const RESULT = "CASE
        WHEN Status = 'error' THEN 'error'
        WHEN Status = 'warning' AND instr(Output, '(ignoring)') > 0 THEN 'ignored'
        WHEN Status = 'warning' THEN 'warning'
        WHEN Status = 'completed' AND Title GLOB '*([0-9]*/[0-9]*)' THEN CASE
            WHEN Title GLOB 'LINKING PACKAGE *' OR Title GLOB 'COPYING PACKAGE *' THEN 'reused'
            WHEN instr(Output, 'Linked to previous snapshot') > 0 OR instr(Output, 'Copied from previous snapshot') > 0 OR instr(Output, 'Already exists (') > 0 THEN 'reused'
            WHEN instr(Output, '(ignoring)') > 0 THEN 'ignored'
            WHEN Title GLOB 'DOWNLOADING *' THEN 'downloaded'
        END
    END";

    public function __construct(int $taskId)
    {
        $this->getConnection('task-log', $taskId);
    }

    /**
     *  Add a new sub step in the database
     */
    public function new(int $stepId, string $identifier, string $title, string $note): void
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO substeps ('Identifier', 'Title', 'Note', 'Status', 'Start', 'Step_id') VALUES (:identifier, :title, :note, 'running', :start, :stepId)");
            $stmt->bindValue(':identifier', $identifier);
            $stmt->bindValue(':title', $title);
            $stmt->bindValue(':note', $note);
            $stmt->bindValue(':start', microtime(true));
            $stmt->bindValue(':stepId', $stepId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Set the latest sub step status
     */
    public function status(int $subStepId, string $status): void
    {
        try {
            $end = microtime(true);

            // Get sub step start time
            $stmt = $this->db->prepare("SELECT Start FROM substeps WHERE Id = :subStepId");
            $stmt->bindValue(':subStepId', $subStepId);
            $result = $stmt->execute();

            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                $start = $row['Start'];
            }

            // Calculate sub step duration
            $duration = $end - $start;

            $stmt = $this->db->prepare("UPDATE substeps SET Status = :status, End = :end, Duration = :duration WHERE Id = :subStepId");
            $stmt->bindValue(':status', $status);
            $stmt->bindValue(':end', microtime(true));
            $stmt->bindValue(':duration', $duration);
            $stmt->bindValue(':subStepId', $subStepId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Get some sub steps of a step, in the order they have been logged
     *  A step can have tens of thousands of sub steps (one per package), so they are never read all at once
     *  @param string $position 'first' or 'last' sub steps of the step, or sub steps logged 'before' or 'after' the sub step $subStepId
     *  @param string $filter Only get the sub steps with this result (see RESULT)
     *  @param callable|null $search Only get the sub steps for which this function returns 1, called with their title and note
     */
    public function getLines(int $stepId, string $position, int $limit, int $subStepId = 0, string $filter = '', callable|null $search = null): array
    {
        $data = [];
        $conditions = $this->searchCondition($search);

        if ($position == 'before') {
            $conditions .= ' AND Id < :subStepId';
        }

        if ($position == 'after') {
            $conditions .= ' AND Id > :subStepId';
        }

        if (!empty($filter)) {
            $conditions .= ' AND ' . self::RESULT . ' = :filter';
        }

        // The last sub steps, or the closest ones before a sub step, are read backwards
        $backwards = in_array($position, ['last', 'before']);

        try {
            $stmt = $this->db->prepare("SELECT Id, Title, Note, Status, Start, Duration, Output FROM substeps
            WHERE Step_id = :stepId" . $conditions . "
            ORDER BY Id " . ($backwards ? 'DESC' : 'ASC') . " LIMIT :limit");
            $stmt->bindValue(':stepId', $stepId, SQLITE3_INTEGER);
            $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);

            if (in_array($position, ['before', 'after'])) {
                $stmt->bindValue(':subStepId', $subStepId, SQLITE3_INTEGER);
            }

            if (!empty($filter)) {
                $stmt->bindValue(':filter', $filter);
            }

            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $backwards ? array_reverse($data) : $data;
    }

    /**
     *  Get the sub steps of a step with the provided Ids
     */
    public function getByIds(int $stepId, array $ids): array
    {
        $data = [];

        // Ids are casted to int as they are directly injected into the query
        $ids = implode(',', array_map('intval', $ids));

        try {
            $stmt = $this->db->prepare("SELECT Id, Title, Note, Status, Start, Duration, Output FROM substeps WHERE Step_id = :stepId AND Id IN (" . $ids . ") ORDER BY Id ASC");
            $stmt->bindValue(':stepId', $stepId, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }

    /**
     *  Count the sub steps of a step by result (see RESULT), the sub steps without result are not returned
     */
    public function countResults(int $stepId, callable|null $search = null): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT " . self::RESULT . " AS Result, COUNT(*) AS Total FROM substeps
            WHERE Step_id = :stepId" . $this->searchCondition($search) . "
            GROUP BY Result");
            $stmt->bindValue(':stepId', $stepId, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if (!empty($row['Result'])) {
                $data[$row['Result']] = (int) $row['Total'];
            }
        }

        return $data;
    }

    /**
     *  Return true if the step has more than $number sub steps, without counting all of them
     */
    public function hasMoreThan(int $stepId, int $number): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM substeps WHERE Step_id = :stepId LIMIT 1 OFFSET :number");
            $stmt->bindValue(':stepId', $stepId, SQLITE3_INTEGER);
            $stmt->bindValue(':number', $number, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        return !$this->db->isempty($result);
    }

    /**
     *  Return the title of the latest sub step of a step
     */
    public function getLatestTitle(int $stepId): string|null
    {
        $data = null;

        try {
            $stmt = $this->db->prepare("SELECT Title FROM substeps WHERE Step_id = :stepId ORDER BY Id DESC LIMIT 1");
            $stmt->bindValue(':stepId', $stepId, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Title'];
        }

        return $data;
    }

    /**
     *  Return the condition of a query only returning the sub steps for which the function $search returns 1
     */
    private function searchCondition(callable|null $search): string
    {
        if ($search === null) {
            return '';
        }

        $this->db->createFunction('search_line', $search, 2, SQLITE3_DETERMINISTIC);

        return ' AND search_line(Title, Note) = 1';
    }

    /**
     *  Return the latest sub step Id
     */
    public function getLatestSubStepId(int $stepId): int|null
    {
        $data = null;

        try {
            $stmt = $this->db->prepare("SELECT Id FROM substeps WHERE Step_id = :stepId ORDER BY Id DESC LIMIT 1");
            $stmt->bindValue(':stepId', $stepId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Id'];
        }

        return $data;
    }

    /**
     *  Return the Ids of the running sub steps of a step
     */
    public function getRunningIds(int $stepId): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT Id FROM substeps WHERE Step_id = :stepId AND Status = 'running'");
            $stmt->bindValue(':stepId', $stepId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row['Id'];
        }

        return $data;
    }

    /**
     *  Return the sub step Id by identifier
     */
    public function getSubStepIdByIdentifier(int $stepId, string $identifier): int
    {
        $data = '';

        try {
            $stmt = $this->db->prepare("SELECT Id FROM substeps WHERE Step_id = :stepId AND Identifier = :identifier ORDER BY Id DESC LIMIT 1");
            $stmt->bindValue(':stepId', $stepId);
            $stmt->bindValue(':identifier', $identifier);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Id'];
        }

        return $data;
    }

    /**
     *  Return the output of the latest sub step
     */
    public function getOutput(int $substepId): string|null
    {
        $data = null;

        try {
            $stmt = $this->db->prepare("SELECT Output FROM substeps WHERE Id = :substepId");
            $stmt->bindValue(':substepId', $substepId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row['Output'];
        }

        return $data;
    }

    /**
     *  Write output to the database
     */
    public function writeOutput(int $substepId, string $output): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE substeps SET Output = :output WHERE Id = :substepId");
            $stmt->bindValue(':output', $output);
            $stmt->bindValue(':substepId', $substepId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return substep status
     */
    public function getStatus(int $substepId): string|null
    {
        $status = null;

        try {
            $stmt = $this->db->prepare("SELECT Status FROM substeps WHERE Id = :substepId");
            $stmt->bindValue(':substepId', $substepId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $status = $row['Status'];
        }

        return $status;
    }
}
