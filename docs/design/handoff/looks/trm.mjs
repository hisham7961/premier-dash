// states of a term: draft|ready|read|broken|slow|refused
export const answers = async (state) => {
  if (state === 'broken') return [[/\/terms\/\d+(\?|$)/, { message: 'x' }, 500]];
  if (state === 'refused') return [[/\/terms\/\d+(\?|$)/, { error: 'not_permitted', message: 'You may not read this.', message_ar: 'لا يحق لك أن تقرأ هذا.' }, 403]];
  if (state === 'slow') return [[/\/terms\/\d+(\?|$)/, 'never']];
  return [[/\/terms\/\d+(\?|$)/, (u, a) => { a.data.may_keep = state !== 'read'; if (!['read','may'].includes(state)) { a.data.state = { value: 'draft', title: { key: 'x', text: 'Draft', text_ar: 'مسودة' } }; a.data.approval_id = null; } return a; }]];
};
