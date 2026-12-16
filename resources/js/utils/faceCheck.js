/**
 * Checks that the attendance photo shows one face, in the outline, looking at the camera. It runs on the device itself
 * (the models are in public/models/face): no photo is sent anywhere, and it works without a connection once loaded.
 */
const MODELS = '/models/face';

/** Sizes and places are parts of the portrait's width or height; the outline's head is at 0.5 across and 0.375 down. */
const FACE = { minHeight: 0.14, maxHeight: 0.42, middleX: 0.5, offX: 0.15, top: 0.22, bottom: 0.56 };
/** Another face at least this big next to the student's is a second person, a smaller one is the crowd behind. */
const SECOND_PERSON = 0.6;
const MIN_BRIGHTNESS = 45;

let loading = null;

/** Loads the face detector once; rejects when it cannot be loaded (called again, it tries again). */
export function loadFaceCheck() {
    loading ??= (async () => {
        const faceapi = await import('@vladmandic/face-api');
        if (!(await faceapi.tf.setBackend('webgl').catch(() => false))) {
            await faceapi.tf.setBackend('cpu');
        }
        await faceapi.tf.ready();
        await Promise.all([faceapi.nets.tinyFaceDetector.loadFromUri(MODELS), faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODELS)]);
        // the first run is slow: done here, not while the student waits
        const blank = document.createElement('canvas');
        blank.width = 240;
        blank.height = 320;
        blank.getContext('2d').fillRect(0, 0, 240, 320);
        await detect(faceapi, blank);
        await faceapi.nets.faceLandmark68TinyNet.detectLandmarks(blank);
        return faceapi;
    })().catch((error) => {
        loading = null;
        throw error;
    });
    return loading;
}

const detect = (faceapi, canvas) => faceapi.detectAllFaces(canvas, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.5 })).withFaceLandmarks(true);

/** The average brightness (0 to 255) of the face. */
function brightness(canvas, box) {
    const x = Math.max(0, Math.round(box.x));
    const y = Math.max(0, Math.round(box.y));
    const width = Math.max(1, Math.min(canvas.width - x, Math.round(box.width)));
    const height = Math.max(1, Math.min(canvas.height - y, Math.round(box.height)));
    const { data } = canvas.getContext('2d').getImageData(x, y, width, height);
    let total = 0;
    for (let i = 0; i < data.length; i += 4) {
        total += 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
    }
    return total / (data.length / 4);
}

/** Both eyes level, and the nose between them. */
function looksAtCamera(landmarks) {
    const points = landmarks.positions;
    const [left, right, nose] = [points[36], points[45], points[30]];
    const apart = right.x - left.x;
    if (apart <= 0) {
        return false;
    }
    const tilt = Math.abs(Math.atan2(right.y - left.y, apart)) * (180 / Math.PI);
    const turn = (nose.x - left.x) / apart;
    return tilt <= 20 && turn >= 0.25 && turn <= 0.75;
}

/** What is wrong with the portrait, in words for the student; null when it can be used. */
export async function faceProblem(canvas) {
    const faceapi = await loadFaceCheck();
    const faces = (await detect(faceapi, canvas)).sort((a, b) => b.detection.box.height - a.detection.box.height);
    if (faces.length === 0) {
        return 'No face found. Fit your head in the outline and keep your face uncovered.';
    }

    const { box } = faces[0].detection;
    if (faces[1] && faces[1].detection.box.height >= box.height * SECOND_PERSON) {
        return 'Only one person can be in the photo.';
    }

    const height = box.height / canvas.height;
    if (height > FACE.maxHeight) {
        return 'Too close. Move back a little.';
    }
    if (height < FACE.minHeight) {
        return 'Too far. Move closer to the camera.';
    }

    const x = (box.x + box.width / 2) / canvas.width;
    const y = (box.y + box.height / 2) / canvas.height;
    if (Math.abs(x - FACE.middleX) > FACE.offX || y < FACE.top || y > FACE.bottom) {
        return 'Move so your face is inside the outline.';
    }
    if (!looksAtCamera(faces[0].landmarks)) {
        return 'Look straight at the camera.';
    }
    if (brightness(canvas, box) < MIN_BRIGHTNESS) {
        return 'Too dark. Move to a brighter place.';
    }
    return null;
}
