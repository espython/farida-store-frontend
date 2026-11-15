import { storePageRoute } from "../storePage";

const route = storePageRoute("shipping");
export const generateMetadata = route.generateMetadata;
export default route.Page;
