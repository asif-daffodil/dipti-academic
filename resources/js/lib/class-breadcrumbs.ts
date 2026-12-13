import { index as batchesIndex, show as batchShow } from '@/routes/batches';
import { show as batchCourseShow } from '@/routes/batches/courses';
import { index as classesIndex, show as classShow } from '@/routes/offerings';
import type { Auth, BreadcrumbItem } from '@/types';
import type { ClassHeaderData } from '@/types/classes';

/**
 * The way back from a class: batch, course, subject. Teachers come from their own class list.
 * This stays an arrow function: Inertia takes any other function for a layout component.
 */
export const classBreadcrumbs = ({
    auth,
    classHeader,
}: {
    auth: Auth;
    classHeader: ClassHeaderData;
}): { breadcrumbs: BreadcrumbItem[] } => {
    const subject = {
        title: classHeader.title,
        href: classShow(classHeader.id),
    };

    if (auth.can?.isTeacher) {
        return {
            breadcrumbs: [{ title: 'Classes', href: classesIndex() }, subject],
        };
    }

    const course = classHeader.courses[0];

    return {
        breadcrumbs: [
            { title: 'Batches', href: batchesIndex() },
            {
                title: classHeader.batch_label,
                href: batchShow(classHeader.batch_id),
            },
            ...(course
                ? [
                      {
                          title: course.code,
                          href: batchCourseShow([
                              classHeader.batch_id,
                              course.id,
                          ]),
                      },
                  ]
                : []),
            subject,
        ],
    };
};
