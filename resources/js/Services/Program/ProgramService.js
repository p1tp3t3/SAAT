import Service from '@/Services/Service';

/**
 * Academic programs: create, update, delete. Each call resolves with the server's { message, program? }.
 */
export default class ProgramService extends Service {
    /** data: { program_name, abbreviation } */
    create(data) {
        return this.sendPostData('admin.programs.store', {}, data);
    }

    update(programId, data) {
        return this.sendPutData('admin.programs.update', programId, data);
    }

    /** Deleted when nothing uses it; otherwise archived. Resolves with { message, archived }. */
    remove(programId) {
        return this.sendDeleteRequest('admin.programs.destroy', programId);
    }

    /** Offers an archived program again for new accounts and activities. */
    restore(programId) {
        return this.sendPostData('admin.programs.restore', programId);
    }
}

export const programService = new ProgramService();
