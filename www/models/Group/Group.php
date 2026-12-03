<?php

namespace Models\Group;

use Controllers\Database\Log as DbLog;
use Exception;

class Group extends \Models\Model
{
    public function __construct(string $type)
    {
        if ($type == 'host') {
            $this->getConnection('hosts');
        }
        if ($type == 'repo') {
            $this->getConnection('main');
        }
    }

    /**
     *  Ajoute un nouveau groupe en base de données
     */
    public function add(string $name)
    {
        try {
            $stmt = $this->db->prepare("INSERT INTO groups (Name) VALUES (:name)");
            $stmt->bindValue(':name', $name);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Delete a group
     *  Also delete group_members entries
     */
    public function delete(string $id)
    {
        /**
         *  Delete all entries in group_members table for this group
         */
        try {
            $stmt = $this->db->prepare("DELETE FROM group_members WHERE Id_group = :id");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        /**
         *  Delete group
         */
        try {
            $stmt = $this->db->prepare("DELETE FROM groups WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Supprime dans les groupes les repos/sections qui n'existent plus
     */
    public function cleanRepos()
    {
        $this->db->exec("DELETE FROM group_members WHERE Id_repo NOT IN (SELECT Id FROM repos)");
    }

    /**
     *  Return the order of the repositories of each group, as an array group Id => JSON list
     */
    public function getReposOrder(): array
    {
        $data = [];

        try {
            $result = $this->db->query("SELECT Id_group, Repos FROM group_repos_order");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[$row['Id_group']] = $row['Repos'];
        }

        return $data;
    }

    /**
     *  Set the order of the repositories of a group (JSON list)
     */
    public function setReposOrder(int $id, string $order): void
    {
        try {
            $stmt = $this->db->prepare("INSERT OR REPLACE INTO group_repos_order (Id_group, Repos) VALUES (:id, :order)");
            $stmt->bindValue(':id', $id);
            $stmt->bindValue(':order', $order);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Delete the order of the repositories of a group
     */
    public function deleteReposOrder(int $id): void
    {
        try {
            $stmt = $this->db->prepare("DELETE FROM group_repos_order WHERE Id_group = :id");
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Retourne l'Id d'un groupe en base de données, à partir de son nom
     */
    public function getIdByName(string $name)
    {
        try {
            $stmt = $this->db->prepare("SELECT Id FROM groups WHERE Name = :name");
            $stmt->bindValue(':name', $name);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $id = $row['Id'];
        }

        return $id;
    }

    /**
     *  Retourne le nom du groupe à partir de son Id en base de données
     */
    public function getNameById(string $id)
    {
        try {
            $stmt = $this->db->prepare("SELECT Name from groups WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $name = $row['Name'];
        }

        return $name;
    }

    /**
     *  LISTER LES INFORMATIONS DE TOUS LES GROUPES
     *  Sauf le groupe par défaut
     */
    public function listAll()
    {
        $result = $this->db->query("SELECT * FROM groups ORDER BY Name ASC");

        $group = [];

        while ($datas = $result->fetchArray(SQLITE3_ASSOC)) {
            $group[] = $datas;
        }

        return $group;
    }

    /**
     *  Vérifie que l'Id du groupe existe en BDD
     *  Retourne true si existe
     *  Retourne false si n'existe pas
     */
    public function existsId(string $groupId)
    {
        try {
            $stmt = $this->db->prepare("SELECT * FROM groups WHERE Id=:id");
            $stmt->bindValue(':id', $groupId);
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
     *  Retourne true si le groupe existe en base de données
     */
    public function exists(string $name)
    {
        try {
            $stmt = $this->db->prepare("SELECT * FROM groups WHERE Name=:name");
            $stmt->bindValue(':name', $name);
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
     *  Update group name in database
     */
    public function updateName(int $id, string $name)
    {
        try {
            $stmt = $this->db->prepare("UPDATE groups SET Name = :name WHERE Id = :id");
            $stmt->bindValue(':name', $name);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the icon of a group, null if the group has the default icon
     */
    public function getIconById(int $id): ?string
    {
        $icon = null;

        try {
            $stmt = $this->db->prepare("SELECT Icon FROM groups WHERE Id = :id");
            $stmt->bindValue(':id', $id);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $icon = $row['Icon'];
        }

        return $icon;
    }

    /**
     *  Update group icon in database, null for the default icon
     */
    public function updateIcon(int $id, ?string $icon): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE groups SET Icon = :icon WHERE Id = :id");
            $stmt->bindValue(':icon', $icon, $icon === null ? SQLITE3_NULL : SQLITE3_TEXT);
            $stmt->bindValue(':id', $id);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the names of the groups using the specified icon
     */
    public function getNamesByIcon(string $icon): array
    {
        $names = [];

        try {
            $stmt = $this->db->prepare("SELECT Name FROM groups WHERE Icon = :icon ORDER BY Name ASC");
            $stmt->bindValue(':icon', $icon);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $names[] = $row['Name'];
        }

        return $names;
    }

    /**
     *  Set the default icon back on the groups using the specified icon
     */
    public function resetIcon(string $icon): void
    {
        try {
            $stmt = $this->db->prepare("UPDATE groups SET Icon = NULL WHERE Icon = :icon");
            $stmt->bindValue(':icon', $icon);
            $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }
    }

    /**
     *  Return the list of repos in a group
     */
    public function getReposMembers(int $id)
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT DISTINCT
            repos.Id AS repoId,
            repos.Name,
            repos.Releasever,
            repos.Dist,
            repos.Section,
            repos.Source,
            repos.Package_type
            FROM group_members 
            INNER JOIN repos
                ON repos.Id = group_members.Id_repo
            INNER JOIN repos_snap
                ON repos_snap.Id_repo = repos.Id
            WHERE repos_snap.Status = 'active' 
            AND Id_group = :id");
            $stmt->bindValue(':id', $id);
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
     *  Return the list of group Ids the specified repo is member of
     */
    public function getRepoGroupsIds(int $repoId): array
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT Id_group FROM group_members WHERE Id_repo = :repoId");
            $stmt->bindValue(':repoId', $repoId);
            $result = $stmt->execute();
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row['Id_group'];
        }

        return $data;
    }

    /**
     *  Return the group Ids of all the repos member of a group, as an array repo Id => list of group Ids
     */
    public function getReposGroupsIds(): array
    {
        $data = [];

        try {
            $result = $this->db->query("SELECT Id_repo, Id_group FROM group_members");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[$row['Id_repo']][] = $row['Id_group'];
        }

        return $data;
    }

    /**
     *  Return the list of repos not in any group
     */
    public function getReposNotMembers()
    {
        $data = [];

        $result = $this->db->query("SELECT DISTINCT
        repos.Id AS repoId,
        repos.Name,
        repos.Releasever,
        repos.Dist,
        repos.Section,
        repos.Source,
        repos.Package_type
        FROM repos
        INNER JOIN repos_snap
            ON repos_snap.Id_repo = repos.Id
        WHERE repos_snap.Status = 'active' AND repos.Id NOT IN (SELECT Id_repo FROM group_members)");

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }

    /**
     *  Return the list of hosts in a group
     */
    public function getHostsMembers(int $id)
    {
        $data = [];

        try {
            $stmt = $this->db->prepare("SELECT
            hosts.Id,
            hosts.Hostname,
            hosts.Ip
            FROM hosts
            INNER JOIN group_members
                ON hosts.Id = group_members.Id_host
            INNER JOIN groups
                ON groups.Id = group_members.Id_group
            WHERE Id_group = :id");
            $stmt->bindValue(':id', $id);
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
     *  Return the list of hosts not in any group
     */
    public function getHostsNotMembers()
    {
        $data = [];

        try {
            $result = $this->db->query("SELECT
            hosts.Id,
            hosts.Hostname,
            hosts.Ip
            FROM hosts
            WHERE hosts.Id NOT IN (SELECT Id_host FROM group_members)");
        } catch (Exception $e) {
            DbLog::error($e);
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[] = $row;
        }

        return $data;
    }
}
