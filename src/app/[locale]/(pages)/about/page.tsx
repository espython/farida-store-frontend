import { storePageRoute } from "../storePage";

const route = storePageRoute("about");
export const generateMetadata = route.generateMetadata;
export default route.Page;
