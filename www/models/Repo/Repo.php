<?php

namespace Models\Repo;

use Exception;
use Controllers\Database\Log as DbLog;

class Repo extends \Models\Model
{
    public function __construct()
    {
        $this->getConnection('main');
    }

    /**
     *  Return all snapshots of a repository, oldest first
     */
    public function getSnapshots(int $repoId, string $status): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT * FROM repos_snap WHERE Id_repo = :repoId AND Status = :status ORDER BY Date ASC, Time ASC, Id ASC");
            $stmt->bindValue(':repoId', $repoId);
            $stmt->bindValue(':status', $status);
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
     *  Retrieve all informations from a repo, snapshot and env in database
     */
    public function getAllById(string|null $repoId, string|null $snapId, string|null $envId) : array
    {
        $data = [];

        try {
            if (!empty($repoId) and !empty($snapId) and !empty($envId)) {
                $stmt = $this->db->prepare("SELECT
                repos.Id AS repoId,
                repos.Name,
                repos.Releasever,
                repos.Dist,
                repos.Section,
                repos.Source,
                repos.Package_type,
                repos.Description,
                repos.Tags,
                repos.Retention,
                repos_snap.Id AS snapId,
                repos_snap.Date,
                repos_snap.Time,
                repos_snap.Signed,
                repos_snap.Arch,
                repos_snap.Advanced_params,
                repos_snap.Type,
                repos_snap.Reconstruct,
                repos_snap.Size,
                repos_snap.Size_human,
                repos_snap.Status,
                repos_snap.Id_repo,
                repos_env.Id AS envId,
                repos_env.Env,
                repos_env.Id_snap
                FROM repos 
                INNER JOIN repos_snap
                    ON repos_snap.Id_repo = repos.Id
                INNER JOIN repos_env
                    ON repos_env.Id_snap = repos_snap.Id
                WHERE repos.Id = :repoId
                AND repos_snap.Id = :snapId
                AND repos_env.Id = :envId");
                $stmt->bindValue(':repoId', $repoId);
                $stmt->bindValue(':snapId', $snapId);
                $stmt->bindValue(':envId', $envId);
            } elseif (!empty($repoId) and !empty($snapId)) {
                $stmt = $this->db->prepare("SELECT
                repos.Id AS repoId,
                repos.Name,
                repos.Releasever,
                repos.Dist,
                repos.Section,
                repos.Source,
                repos.Package_type,
                repos.Description,
                repos.Tags,
                repos.Retention,
                repos_snap.Id AS snapId,
                repos_snap.Date,
                repos_snap.Time,
                repos_snap.Signed,
                repos_snap.Arch,
                repos_snap.Advanced_params,
                repos_snap.Type,
                repos_snap.Reconstruct,
                repos_snap.Size,
                repos_snap.Size_human,
                repos_snap.Status,
                repos_snap.Id_repo
                FROM repos 
                INNER JOIN repos_snap
                    ON repos_snap.Id_repo = repos.Id
                WHERE repos.Id = :repoId
                AND repos_snap.Id = :snapId");
                $stmt->bindValue(':repoId', $repoId);
                $stmt->bindValue(':snapId', $snapId);
            } elseif (!empty($repoId)) {
                $stmt = $this->db->prepare("SELECT
                repos.Id AS repoId,
                repos.Name,
                repos.Releasever,
                repos.Dist,
                repos.Section,
                repos.Source,
                repos.Package_type,
                repos.Description,
                repos.Tags,
                repos.Retention
                FROM repos
                WHERE repos.Id = :repoId");
                $stmt->bindValue(':repoId', $repoId);
            } elseif (!empty($snapId)) {
                $stmt = $this->db->prepare("SELECT
                repos.Id AS repoId,
                repos.Name,
                repos.Releasever,
                repos.Dist,
                repos.Section,
                repos.Source,
                repos.Package_type,
                repos.Description,
                repos.Tags,
                repos.Retention,
                repos_snap.Id AS snapId,
                repos_snap.Date,
                repos_snap.Time,
                repos_snap.Signed,
                repos_snap.Arch,
                repos_snap.Advanced_params,
                repos_snap.Type,
                repos_snap.Reconstruct,
                repos_snap.Size,
                repos_snap.Size_human,
                repos_snap.Status,
                repos_snap.Id_repo
                FROM repos
                INNER JOIN repos_snap
                    ON repos_snap.Id_repo = repos.Id
                WHERE repos_snap.Id = :snapId");
                $stmt->bindValue(':snapId', $snapId);
            } elseif (!empty($envId)) {
                $stmt = $this->db->prepare("SELECT
                repos.Id AS repoId,
                repos.Name,
                repos.Releasever,
                repos.Dist,
                repos.Section,
                repos.Source,
                repos.Package_type,
                repos.Description,
                repos.Tags,
                repos.Retention,
                repos_snap.Id AS snapId,
                repos_snap.Date,
                repos_snap.Time,
                repos_snap.Signed,
                repos_snap.Arch,
                repos_snap.Advanced_params,
                repos_snap.Type,
                repos_snap.Reconstruct,
                repos_snap.Size,
                repos_snap.Size_human,
                repos_snap.Status,
                repos_snap.Id_repo,
                repos_env.Id AS envId,
                repos_env.Env,
                repos_env.Id_snap
                FROM repos
                INNER JOIN repos_snap
                    ON repos_snap.Id_repo = repos.Id
                INNER JOIN repos_env
                    ON repos_env.Id_snap = repos_snap.Id
                WHERE repos_env.Id = :envId");
                $stmt->bindValue(':envId', $envId);
            }

            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        // Throw an exception if no data found
        if ($this->db->isempty($result) === true) {
            throw new Exception('cannot find repository with specified Id');
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data = $row;
        }

        return $data;
    }

    /**
     *  Return latest snapshot Id from repo Id
     *  Time is sorted as text, which works with both formats (H:i:s and legacy H:i, see Snapshot::getDirName()): on the same minute,
     *  a legacy snapshot is sorted as the oldest, as it was necessarily created before the upgrade to 6.5.0
     */
    public function getLatestSnapId(int $repoId) : int|null
    {
        $snapId = null;

        try {
            $stmt = $this->db->prepare("SELECT Id FROM repos_snap WHERE Id_repo = :repoId AND Status = 'active' ORDER BY Date DESC, Time DESC, Id DESC LIMIT 1");
            $stmt->bindValue(':repoId', $repoId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $snapId = $row['Id'];
        }

        return $snapId;
    }

    public function getEnvIdBySnapId(string $snapId)
    {
        $envId = [];

        try {
            $stmt = $this->db->prepare("SELECT Id FROM repos_env WHERE Id_snap = :snapId");
            $stmt->bindValue(':snapId', $snapId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $envId[] = $row['Id'];
        }

        return $envId;
    }

    /**
     *  Delete a repository from the database
     */
    public function delete(int $repoId): void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM repos WHERE Id = :repoId");
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Get unused repos Id (repos that have no active snapshot and so are not visible from web UI)
     */
    public function getUnused() : array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT
            repos.Id,
            repos.Name,
            repos.Releasever,
            repos.Dist,
            repos.Section
            FROM repos
            WHERE repos.Id NOT IN (
            SELECT DISTINCT repos.Id FROM repos
            LEFT JOIN repos_snap
            ON repos_snap.Id_repo = repos.Id
            LEFT JOIN repos_env
            ON repos_env.Id_snap = repos_snap.Id
            WHERE repos_snap.Status = 'active')");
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
     *  Return true if a repo Id exists in database
     */
    public function existsId(string $id) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM repos WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result) === true) {
            return false;
        }

        return true;
    }

    /**
     *  Return true if a snapshot Id exists in database
     */
    public function existsSnapId(string $id) : bool
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM repos_snap WHERE Id = :id AND Status = 'active'");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result) === true) {
            return false;
        }

        return true;
    }

    /**
     *  Return true if env exists, based on its name and the snapshot Id it points to
     */
    public function existsSnapIdEnv(string $snapId, string $env)
    {
        try {
            $stmt = $this->db->prepare("SELECT repos_snap.Id
            FROM repos_snap
            INNER JOIN repos_env
                ON repos_env.Id_snap = repos_snap.Id
            WHERE repos_snap.Id = :snapId
            AND repos_env.Env = :env");
            $stmt->bindValue(':snapId', $snapId);
            $stmt->bindValue(':env', $env);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        if ($this->db->isempty($result) === true) {
            return false;
        }

        return true;
    }

    /**
     *  Retourne le nombre total de repos
     */
    public function count()
    {
        try {
            $result = $this->db->query("SELECT DISTINCT
            repos.Name,
            repos.Releasever,
            repos.Dist,
            repos.Section
            FROM repos 
            LEFT JOIN repos_snap
                ON repos.Id = repos_snap.Id_repo
            WHERE repos_snap.Status = 'active'");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        return $this->db->count($result);
    }

    /**
     *  Ajout du repo au groupe spécifié en base de données
     */
    public function addToGroup(string $repoId, string $groupId)
    {
        /**
         *  On vérifie d'abord que le repo n'est pas déjà membre du groupe
         *  Le raffraichissement du <select> peut provoquer deux fois l'ajout du repo dans le groupe, donc on fait cette vérification pour palier à ce bug
         */
        try {
            $stmt = $this->db->prepare("SELECT Id FROM group_members WHERE Id_repo = :repoId AND Id_group = :groupId");
            $stmt->bindValue(':repoId', $repoId);
            $stmt->bindValue(':groupId', $groupId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        /**
         *  Si le repo est déjà présent on ne fait rien
         */
        if ($this->db->isempty($result) === false) {
            return;
        }

        try {
            $stmt = $this->db->prepare("INSERT INTO group_members (Id_repo, Id_group) VALUES (:id_repo, :id_group)");
            $stmt->bindValue(':id_repo', $repoId);
            $stmt->bindValue(':id_group', $groupId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Retrait d'un repo du groupe spécifié
     */
    public function removeFromGroup(string $repoId, string $groupId = '') : void
    {
        try {
            /**
             *  Si on a précisé l'Id du groupe
             */
            if (!empty($groupId)) {
                $stmt = $this->db->prepare("DELETE FROM group_members WHERE Id_repo = :repoId AND Id_group = :groupId");
                $stmt->bindValue(':groupId', $groupId);
            } else {
                $stmt = $this->db->prepare("DELETE FROM group_members WHERE Id_repo = :repoId");
            }
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update name in database
     */
    public function updateName(int $repoId, string $name): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Name = :name WHERE Id = :repoId");
            $stmt->bindValue(':name', $name);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update dist in database
     */
    public function updateDist(int $repoId, string $dist): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Dist = :dist WHERE Id = :repoId");
            $stmt->bindValue(':dist', $dist);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update section in database
     */
    public function updateSection(int $repoId, string $section): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Section = :section WHERE Id = :repoId");
            $stmt->bindValue(':section', $section);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update release version in database
     */
    public function updateReleasever(int $repoId, string $releasever): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Releasever = :releasever WHERE Id = :repoId");
            $stmt->bindValue(':releasever', $releasever);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update source repository in database
     */
    public function updateSource(int $repoId, string $source): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Source = :source WHERE Id = :repoId");
            $stmt->bindValue(':source', $source);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update snapshots retention (null: global setting)
     */
    public function updateRetention(int $repoId, int|null $retention): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Retention = :retention WHERE Id = :repoId");
            $stmt->bindValue(':retention', $retention, $retention === null ? SQLITE3_NULL : SQLITE3_INTEGER);
            $stmt->bindValue(':repoId', $repoId);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        unset($stmt);
    }

    /**
     *  Update description
     */
    public function updateDescription(int $id, string $description): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Description = :description WHERE Id = :id");
            $stmt->bindValue(':description', $description);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Update tags
     */
    public function updateTags(int $id, string $tags): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE repos SET Tags = :tags WHERE Id = :id");
            $stmt->bindValue(':tags', $tags);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }
}
