import { storePageRoute } from "../storePage";

const route = storePageRoute("terms");
export const generateMetadata = route.generateMetadata;
export default route.Page;
