import Service from '@/Services/Service';

/**
 * Backups (administrators): making, downloading and deleting them. Each call resolves with the server's { message }.
 */
export default class BackupService extends Service {
    /** Makes a backup of the database and (withFiles) the uploaded files. */
    create(withFiles = true) {
        return this.sendPostData('admin.backups.store', {}, { files: withFiles ? 1 : 0 }, { timeout: 0 });
    }

    /** Downloads a backup (.zip). */
    download(name) {
        return this.downloadFile('admin.backups.download', name);
    }

    remove(name) {
        return this.sendDeleteRequest('admin.backups.destroy', name);
    }
}

export const backupService = new BackupService();
