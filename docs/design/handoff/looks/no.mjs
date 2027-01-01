// every answer of the centre: NO-STATE | broken | refused
export const answers = (state) => [[/enterprise\/companies\/\d+\/(?!views)[a-z-]+/, state === 'refused' ? { message: 'This action is unauthorized.' } : { message: 'The server is not there.' }, state === 'refused' ? 403 : 500]];
