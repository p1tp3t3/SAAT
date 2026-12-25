import Service from '@/Services/Service';

/**
 * Academic programs: create, update, delete. Each call resolves with the server's { message, program? }.
 */
export default class ProgramService extends Service {
    /** data: { program_name, abbreviation, has_sections, sections: [{ id?, year_level, name }] } */
    create(data) {
        return this.sendPostData('programs.store', {}, data);
    }

    update(programId, data) {
        return this.sendPutData('programs.update', programId, data);
    }

    /** Deleted when nothing uses it; otherwise archived. Resolves with { message, archived }. */
    remove(programId) {
        return this.sendDeleteRequest('programs.destroy', programId);
    }

    /** Offers an archived program again for new accounts and activities. */
    restore(programId) {
        return this.sendPostData('programs.restore', programId);
    }
}

export const programService = new ProgramService();
