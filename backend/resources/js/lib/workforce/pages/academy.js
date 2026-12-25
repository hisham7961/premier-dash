const academy = 'workforce.academy';
const lessons = 'workforce.lessons';

export default [
    { id: academy, to: '/workforce/academy', key: 'academy', group: 'learning', component: () => import('../../../pages/workforce/academy/AcademyPage.vue') },
    { id: 'workforce.academyEmployee', to: '/workforce/academy/employees/:deployment(\\d+)', key: 'academyEmployee', within: academy, component: () => import('../../../pages/workforce/academy/AcademyEmployeePage.vue') },
    { id: 'workforce.trial', to: '/workforce/academy/trials/:trial(\\d+)', key: 'trial', within: academy, component: () => import('../../../pages/workforce/academy/TrialPage.vue') },
    { id: 'workforce.materials', to: '/workforce/academy/materials', key: 'materials', within: academy, component: () => import('../../../pages/workforce/academy/MaterialsPage.vue') },
    { id: 'workforce.material', to: '/workforce/academy/materials/:material(\\d+)', key: 'material', within: academy, component: () => import('../../../pages/workforce/academy/MaterialPage.vue') },
    { id: 'workforce.exercises', to: '/workforce/academy/exercises', key: 'exercises', within: academy, component: () => import('../../../pages/workforce/academy/ExercisesPage.vue') },
    { id: 'workforce.feedback', to: '/workforce/academy/feedback', key: 'feedback', within: academy, component: () => import('../../../pages/workforce/academy/FeedbackPage.vue') },
    { id: lessons, to: '/workforce/lessons', key: 'lessons', group: 'learning', component: () => import('../../../pages/workforce/academy/LessonsPage.vue') },
    { id: 'workforce.lesson', to: '/workforce/lessons/:lesson(\\d+)', key: 'lesson', within: lessons, component: () => import('../../../pages/workforce/academy/LessonPage.vue') },
];
