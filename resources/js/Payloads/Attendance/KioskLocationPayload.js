import Payload from '@/Payloads/Payload';

/** Where a kiosk's device is (KioskLocationRequest). data: { latitude, longitude, accuracy } */
export default class KioskLocationPayload extends Payload {
    toObject() {
        const { latitude, longitude, accuracy = null } = this.data;

        return { latitude, longitude, accuracy };
    }
}
