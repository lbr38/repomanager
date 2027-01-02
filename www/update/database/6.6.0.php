<?php
/**
 *  6.6.0 update
 */

/**
 *  Purge the snapshots deleted before version 6.2.0, which were marked as 'deleted' instead of being deleted from the database (see 6.2.0 update),
 *  and the repositories, environments, groups and profiles members that no longer relate to anything
 *  The order matters: a repository is deleted once its last snapshot is, an environment once its snapshot is
 *  Mirrors are never deleted, a mirror without snapshot is valid (e.g. never synced)
 */
try {
    $this->beginTransaction();

    // Repositories
    $this->db->exec("DELETE FROM repos_snap WHERE Status != 'active' OR Id_repo NOT IN (SELECT Id FROM repos)");
    $this->db->exec("DELETE FROM repos WHERE Id NOT IN (SELECT Id_repo FROM repos_snap)");
    $this->db->exec("DELETE FROM repos_env WHERE Id_snap NOT IN (SELECT Id FROM repos_snap)");
    $this->db->exec("DELETE FROM group_members WHERE Id_repo NOT IN (SELECT Id FROM repos)");
    $this->db->exec("DELETE FROM profile_repo_members WHERE Id_repo NOT IN (SELECT Id FROM repos)");

    // Mirrors
    $this->db->exec("DELETE FROM mirrors_snap WHERE Status != 'active' OR Id_mirror NOT IN (SELECT Id FROM mirrors)");
    $this->db->exec("DELETE FROM mirrors_env WHERE Id_snap NOT IN (SELECT Id FROM mirrors_snap)");

    $this->commit();
} catch (Exception $e) {
    $this->rollback();
    throw new Exception('could not purge deleted snapshots: ' . $e->getMessage());
}
