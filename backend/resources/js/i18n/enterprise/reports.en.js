/* Reports a provider makes first, and the storage it puts them in: `StorageOfAnAccount.vue`. */
export default {
    title: 'Where the provider puts its reports',
    says: 'This provider writes a report into a storage of a large cloud and hands out its name. We ask only names that one of you has confirmed.',
    waits: 'A reading waits for you',
    waitsSays: 'The provider put a report at {host}. Nothing is read from there until somebody confirms this name.',
    met: 'Named by the provider on {at}', decided: '{name}, {at}',
    approve: 'Confirm this name', approveTitle: 'Read reports from this storage?',
    approveSays: 'Reports of this account will be read from {host}, and from no other name. None of our keys go there. Refuse it if you do not expect a report from this provider.',
    approved: 'Confirmed. The reading goes on by itself.',
    refuse: 'Refuse', refuseTitle: 'Refuse this storage?', refuseSays: 'Nothing will be read from {host}, and readings that need it stay still.', refused: 'Refused.',
    takeBack: 'Take back', takeBackTitle: 'Take the approval back?', takeBackSays: 'Reports will no longer be read from {host}. What was read stays.', takenBack: 'Taken back.',
};
