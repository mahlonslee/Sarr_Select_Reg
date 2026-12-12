/*
 * Choosing the square of a photo that its thumbnail shows
 * (templates/photos/edit.php, DECISIONS D51).
 *
 * The form has three sliders: how far across the picture the centre of the
 * square is, how far down, and the zoom. They work without this script. With
 * it, the picture is shown with the chosen square drawn on it, the square can
 * be dragged, and it follows the sliders.
 *
 * The square is worked out the same way as on the server
 * (Photos\ImageResizer::square()): its side is the picture's shorter side
 * divided by the zoom, and it is pushed back inside the picture when its
 * centre is too near an edge.
 *
 * HTML it works with:
 *   <form data-photo-frame>
 *       <div data-frame-stage hidden>
 *           <img data-frame-picture src="...">
 *           <div data-frame-square></div>
 *       </div>
 *       <input type="range" name="frame_x" min="0" max="1" step="0.01">
 *       <input type="range" name="frame_y" min="0" max="1" step="0.01">
 *       <input type="range" name="frame_zoom" min="1" max="4" step="0.05">
 *   </form>
 */

const form = document.querySelector('[data-photo-frame]');
if (form) {
    setUp(form);
}

function setUp(form) {
    const stage = form.querySelector('[data-frame-stage]');
    const picture = form.querySelector('[data-frame-picture]');
    const square = form.querySelector('[data-frame-square]');
    const across = form.elements.frame_x;
    const down = form.elements.frame_y;
    const zoom = form.elements.frame_zoom;

    stage.hidden = false;

    /** Draw the square where the three sliders say it is. */
    function draw() {
        const width = picture.clientWidth;
        const height = picture.clientHeight;
        if (width === 0 || height === 0) {
            return; // The picture has not loaded yet.
        }
        const side = Math.min(width, height) / Number(zoom.value);
        const left = clamp(Number(across.value) * width - side / 2, 0, width - side);
        const top = clamp(Number(down.value) * height - side / 2, 0, height - side);
        square.style.width = side + 'px';
        square.style.height = side + 'px';
        square.style.left = left + 'px';
        square.style.top = top + 'px';
    }

    /** Put the centre of the square where the pointer is. */
    function moveTo(event) {
        const box = picture.getBoundingClientRect();
        across.value = clamp((event.clientX - box.left) / box.width, 0, 1).toFixed(2);
        down.value = clamp((event.clientY - box.top) / box.height, 0, 1).toFixed(2);
        draw();
    }

    stage.addEventListener('pointerdown', (event) => {
        event.preventDefault();
        stage.setPointerCapture(event.pointerId);
        moveTo(event);
    });
    stage.addEventListener('pointermove', (event) => {
        if (stage.hasPointerCapture(event.pointerId)) {
            moveTo(event);
        }
    });

    for (const slider of [across, down, zoom]) {
        slider.addEventListener('input', draw);
    }
    picture.addEventListener('load', draw);
    window.addEventListener('resize', draw);
    draw();
}

function clamp(value, least, most) {
    return Math.min(Math.max(value, least), most);
}
