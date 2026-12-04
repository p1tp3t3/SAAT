import Service from '@/Services/Service';

/**
 * The signed-in student's profile picture. Each call resolves with { message, avatar_url }.
 */
export default class ProfileService extends Service {
    /** photo: the cropped image (a File / Blob). */
    updatePhoto(photo) {
        const data = new FormData();
        data.set('photo', photo, photo.name || 'profile.jpg');
        return this.sendPostData('profile.photo.update', {}, data);
    }

    removePhoto() {
        return this.sendDeleteRequest('profile.photo.destroy');
    }
}

export const profileService = new ProfileService();
