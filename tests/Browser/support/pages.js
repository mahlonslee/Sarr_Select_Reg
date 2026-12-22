/**
 * The pages the browser tests open, and who opens each.
 *
 * To add a page, add a line: [address, the roles it is looked at as, the roles it
 * is refused to]. A name in braces is a record of site/make-records.php. Look at a
 * page as every role that is shown something different on it; a role that sees the
 * same as another adds time and finds nothing. A visitor who is refused must be sent
 * to the sign-in page, and a member must get "Not allowed" (403).
 */
const EVERYONE = ['visitor', 'growerA', 'moderator', 'admin'];
const MEMBERS = ['growerB', 'moderator'];

export const PAGES = [
    // Everyone
    ['/', ['visitor', 'growerA', 'admin']],
    ['/about', ['visitor']],
    ['/privacy', ['visitor']],
    ['/sign-in', ['visitor']],
    ['/register', ['visitor']],
    ['/register/received', ['visitor']],
    ['/growers', ['visitor']],
    ['/growers/{growerNumber}', ['visitor', 'admin']],
    ['/classification', ['visitor']],

    // Crosses, Seed Crosses, Growouts
    ['/crosses', ['visitor', 'growerA']],
    ['/crosses?q=flava&page=2', ['visitor']],
    ['/crosses/{cross}', EVERYONE],
    ['/crosses/new', ['growerA'], ['visitor']],
    ['/crosses/{cross}/edit', ['growerA', 'moderator'], ['visitor', 'growerB']],
    ['/crosses/{reciprocal}/edit', ['growerB'], ['visitor', 'growerA']],
    ['/crosses/{cross}/seed-crosses/new', ['growerB'], ['visitor']],
    ['/seed-crosses/{seedCross}', EVERYONE],
    ['/seed-crosses/{seedCross}/edit', ['growerA'], ['visitor', 'growerB']],
    ['/seed-crosses/{seedCross}/growouts/new', ['growerB'], ['visitor']],
    ['/growouts/{growout}', EVERYONE],
    ['/growouts/{growout}/edit', ['growerA', 'moderator'], ['visitor', 'growerB']],
    ['/growouts/{growout}/plants/new', ['growerA'], ['visitor', 'growerB']],
    ['/growouts/{growout}/reports/new', ['growerA'], ['visitor', 'growerB']],
    ['/growouts/{growout}/photos/new', ['growerA'], ['visitor', 'growerB']],

    // Plants
    ['/plants', ['visitor', 'growerA', 'admin']],
    ['/plants?q=browser+test', ['visitor']],
    ['/plants?q=no-such-plant', ['visitor']],
    // A botanist's name, and the plants it leads to: Flava (2) with Leucophylla (3) and no other species.
    ['/plants?q=S.+x+moorei', ['visitor']],
    ['/plants?species=2&with=3', ['visitor']],
    ['/plants/{namedHybrid}', ['visitor', 'growerB']],
    ['/plants?generation=bc1', ['visitor']],
    ['/plants/{plant}', ['visitor', 'growerA', 'growerB', 'moderator', 'admin']],
    ['/plants/{barePlant}', ['visitor', 'growerA']],
    ['/plants/{longPlant}', ['visitor', 'growerA']],
    ['/plants/{unbrokenPlant}', ['visitor', 'growerB']],
    ['/plants?q=Donaudampf', ['visitor']],
    ['/plants/{registeredPlant}', ['visitor', 'admin']],
    ['/plants/{cultivar}', ['visitor', 'growerA']],
    ['/plants/{descendant}/pedigree?generations=6', ['visitor', 'growerA']],
    ['/plants/{barePlant}/pedigree', ['visitor', 'growerA']],
    ['/plants/{labelledPlant}', ['visitor']],
    ['/plants/{labelledPlant}/edit', ['growerA'], ['visitor', 'growerB']],
    ['/plants?q=browser+test+lantern', ['visitor']],
    ['/plants/new', ['growerA'], ['visitor']],
    ['/plants/{plant}/edit', ['growerA', 'moderator'], ['visitor', 'growerB']],
    ['/plants/{plant}/icps', ['admin', 'moderator'], ['visitor', 'growerA']],
    ['/plants/{declinedPlant}/requests/new', ['growerB'], ['visitor']],

    // Cultivars
    ['/cultivars', ['visitor', 'admin']],
    ['/cultivars?q=no-such-cultivar', ['visitor']],
    ['/cultivars/{icpsCultivar}', ['visitor', 'moderator']],
    ['/cultivars/{confirmedCultivar}', ['visitor']],
    ['/cultivars/new', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/cultivars/{icpsCultivar}/edit', ['admin', 'moderator'], ['visitor', 'growerA']],
    ['/cultivars/{confirmedCultivar}/edit', ['admin'], ['visitor']],

    // Collection records, notes and grow reports, photos
    ['/copies/{copy}', ['visitor', 'growerA', 'moderator']],
    ['/copies/{copy}/edit', ['growerA'], ['visitor', 'growerB']],
    ['/copies/{copy}/reports/new', ['growerA'], ['visitor', 'growerB']],
    ['/copies/{copy}/photos/new', ['growerA'], ['visitor', 'growerB']],
    ['/copies/{copyB}/receipts/new', ['growerB'], ['visitor', 'growerA']],
    ['/copies/{copyB}/receipts/{receipt}/edit', ['growerB'], ['visitor', 'growerA']],
    ['/reports/{copyReport}/edit', ['growerA', 'moderator'], ['visitor', 'growerB']],
    ['/reports/{copyReport}/photos/new', ['growerA'], ['visitor', 'growerB']],
    ['/photos/{photo}/view', ['visitor', 'growerA', 'growerB']],
    ['/photos/{photo}/edit', ['growerA'], ['visitor', 'growerB']],

    // A member's own pages
    ['/account', MEMBERS, ['visitor']],
    ['/my/collection', ['growerA', 'growerB'], ['visitor']],
    ['/my/collection/import', ['admin', 'moderator'], ['visitor', 'growerA']],
    ['/my/collection/import/columns', ['admin'], ['visitor', 'growerA']],
    ['/my/collection/import/check', ['admin'], ['visitor', 'growerA']],
    ['/my/collection/import/confirm', ['admin'], ['visitor', 'growerA']],
    ['/my/requests', ['growerA', 'growerB'], ['visitor']],
    ['/my/suggestions', ['growerA', 'growerB'], ['visitor']],
    ['/requests/{request}', ['visitor', 'growerB', 'moderator']],
    ['/requests/{decidedRequest}', ['visitor']],
    ['/corrections/new?kind=plant&id={plantId}', ['growerB'], ['visitor', 'growerA']],
    ['/corrections/{suggestion}', ['growerA', 'growerB', 'moderator'], ['visitor']],

    // Moderators
    ['/reviews', ['moderator', 'admin'], ['visitor', 'growerA']],
    ['/history/plant/{plantId}', ['moderator'], ['visitor', 'growerA']],

    // Admins
    ['/admin', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/users', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/change-log', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/backups', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/settings', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/fields', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/fields/plant', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/fields/plant/new', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/fields/plant/preview', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/field/{plantField}', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/lists', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/lists/{list}', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/lists/1', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/classification-names', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/classification-names/1', ['admin'], ['visitor', 'growerA', 'moderator']],
    ['/admin/variety-matches', ['admin'], ['visitor', 'growerA', 'moderator']],
].map(([path, roles, refused = []]) => ({ path, roles, refused }));

/** Pages that answer with another status than 200, and must still look like the site. */
export const ERROR_PAGES = [
    { path: '/plants/{removedPlant}', role: 'visitor', status: 410 },
    { path: '/plants/{removedPlant}', role: 'moderator', status: 410 },
    { path: '/no-such-page', role: 'visitor', status: 404 },
    { path: '/admin', role: 'growerA', status: 403 },
];
