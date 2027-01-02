import { useInstitutionStore } from '../../store/institutionStore'

// D365 BELL.3: the bell of an institution's people and that of the platform's own people (central host) are two addresses with one shape
export const useNotificationsUrl = () => (useInstitutionStore(s => s.isCentral) ? '/writer/notifications' : '/notifications')
