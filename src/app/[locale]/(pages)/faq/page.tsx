import { storePageRoute } from "../storePage";

const route = storePageRoute("faq");
export const generateMetadata = route.generateMetadata;
export default route.Page;
