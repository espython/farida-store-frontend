import { storePageRoute } from "../storePage";

const route = storePageRoute("privacy");
export const generateMetadata = route.generateMetadata;
export default route.Page;
